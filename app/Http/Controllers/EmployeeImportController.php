<?php

namespace App\Http\Controllers;

use App\Models\EmployeeImportRun;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use App\Services\EmployeeImport;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Importing employees from Excel (role:admin,rh): download the template,
 * upload a file and see the dry run, import it (the valid rows only, if HR
 * agrees to leave the rejected ones out), then invite the new employees to
 * choose their password. Every import is kept in the history with its counts.
 *
 * The uploaded file waits on the "uploads" disk under a random name (the
 * "token") between the check and the import, and is deleted after. That disk
 * can be a cloud bucket (Laravel Cloud), so the file is read through a
 * temporary local copy, and any instance can serve the next step. Files never
 * confirmed are deleted by imports:prune.
 */
class EmployeeImportController extends Controller
{
    public function __construct(private readonly EmployeeImport $import) {}

    public function index(Request $request): Response
    {
        $token = $this->token($request->query('fichier'));

        return Inertia::render('Admin/Import', [
            'token' => $token,
            'check' => $token ? $this->withFile($token, fn (string $path) => $this->import->present($this->import->check($path, $request->user()))) : null,
            // The same file was already imported: harmless, but worth knowing.
            'already_imported_at' => $token ? $this->withFile($token, fn (string $path) => EmployeeImportRun::where('file_hash', hash_file('sha256', $path))->latest('id')->first()?->created_at?->toIso8601String()) : null,
            'columns' => collect(EmployeeImport::COLUMNS)->map(fn (array $c) => ['heading' => $c[0], 'required' => $c[1], 'hint' => $c[2]])->values(),
            // Set after an import: the new accounts to invite.
            'imported' => session('imported'),
            'history' => EmployeeImportRun::with('user:id,name')->latest('id')->limit(10)->get()->map->present(),
            'keep_days' => EmployeeImportRun::KEEP_REJECTS_DAYS,
        ]);
    }

    public function template(): BinaryFileResponse
    {
        return response()->download($this->import->template(), 'modele-import-employes.xlsx')->deleteFileAfterSend();
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']],
            ['file.required' => 'Choisissez un fichier.', 'file.mimes' => 'Le fichier doit être un classeur Excel (.xlsx) ou un CSV.'],
        );

        $file = $request->file('file');
        $token = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        $file->storeAs($this->directory(), $token, EmployeeImportRun::DISK);
        // For the history: the stored file only has a random name.
        $request->session()->put($this->nameKey($token), Str::limit(basename($file->getClientOriginalName()), 150, ''));

        return to_route('admin.import.index', ['fichier' => $token]);
    }

    /** The rejected rows of a file not imported yet. */
    public function rejects(Request $request, string $token): BinaryFileResponse
    {
        $token = $this->token($token) ?? abort(404);

        return response()
            ->download($this->withFile($token, fn (string $path) => $this->import->rejects($this->import->check($path, $request->user()))), 'rejets-import.xlsx')
            ->deleteFileAfterSend();
    }

    /** The rejected rows of a past import, kept for a while. */
    public function pastRejects(Request $request, EmployeeImportRun $run): StreamedResponse
    {
        abort_unless($run->hasRejects(), 404);
        PersonalDataAccess::record($request->user(), null, 'import_rejects', "Import du {$run->created_at->format('d/m/Y')} : {$run->rejected_count} ligne(s)");

        return Storage::disk(EmployeeImportRun::DISK)->download((string) $run->rejects_path, "rejets-import-{$run->created_at->format('Y-m-d')}.xlsx");
    }

    public function confirm(Request $request, string $token): RedirectResponse
    {
        // How many rejected rows HR agreed to leave out (none: the file must be clean).
        $accepted = (int) ($request->validate(['rejected' => ['nullable', 'integer', 'min:0']])['rejected'] ?? 0);
        $token = $this->token($token) ?? abort(404);

        // One import at a time per company: two at once would both create the same people.
        $lock = Cache::lock('employee-import:'.app(CurrentCompany::class)->idOrFail(), 600);
        if (! $lock->get()) {
            return to_route('admin.import.index', ['fichier' => $token])->withErrors(['file' => 'Un import est déjà en cours : réessayez dans un instant.']);
        }

        try {
            // Imported by another request since the first look.
            $token = $this->token($token) ?? abort(404);
            [$result, $run] = $this->withFile($token, function (string $path) use ($request, $accepted, $token) {
                $result = $this->import->import($path, $request->user(), $accepted);

                return [$result, $this->keep($request, $token, $path, $result)];
            });
            Storage::disk(EmployeeImportRun::DISK)->delete($this->directory().'/'.$token);
        } catch (ValidationException $e) {
            // Back to the dry run, done again with what is in the app now.
            return to_route('admin.import.index', ['fichier' => $token])->withErrors($e->errors());
        } finally {
            $lock->release();
        }

        return to_route('admin.import.index')
            ->with('imported', [
                'created' => User::whereKey($result['created'])->orderBy('name')->get(['id', 'name', 'email']),
                'departments' => $result['departments'],
                'run' => $run->present(),
            ])
            ->with('success', count($result['created']).' employé(s) créé(s), '.$result['updated'].' mis à jour, '.$result['unchanged'].' déjà à jour, '.$run->rejected_count.' rejeté(s).');
    }

    /**
     * Adds an import to the history, with its rejected rows as a file.
     *
     * @param  array{created: list<int>, updated: int, unchanged: int, departments: int, check: array<string, mixed>}  $result
     */
    private function keep(Request $request, string $token, string $path, array $result): EmployeeImportRun
    {
        $rejectsPath = null;
        if ($result['check']['errors'] > 0) {
            $rejects = $this->import->rejects($result['check']);
            $rejectsPath = app(CurrentCompany::class)->storagePath(EmployeeImportRun::REJECTS_DIRECTORY.'/'.Str::uuid().'.xlsx');
            Storage::disk(EmployeeImportRun::DISK)->put($rejectsPath, (string) file_get_contents($rejects));
            @unlink($rejects);
        }

        return EmployeeImportRun::create([
            'user_id' => $request->user()->id,
            'file_name' => $request->session()->pull($this->nameKey($token), 'Fichier importé'),
            'file_hash' => hash_file('sha256', $path),
            'read_count' => $result['check']['read'],
            'created_count' => count($result['created']),
            'updated_count' => $result['updated'],
            'unchanged_count' => $result['unchanged'],
            'rejected_count' => $result['check']['errors'],
            'rejects_path' => $rejectsPath,
        ]);
    }

    /** Sends the welcome e-mail (link to choose a password, valid 7 days) to the given employees. */
    public function invite(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $sent = 0;
        $failed = 0;

        foreach (User::whereKey($ids)->whereNull('deactivated_at')->get() as $user) {
            if (! $request->user()->canManageAccount($user) || $user->is($request->user())) {
                continue;
            }

            try {
                $user->notify(EmployeeInvitation::to($user));
                $user->forceFill(['invited_at' => now()])->save();
                $sent++;
            } catch (TransportExceptionInterface $e) {
                report($e);
                $failed++;
            }
        }

        if ($failed) {
            return back()->withErrors(['invite' => "{$sent} invitation(s) envoyée(s), {$failed} en échec : vérifiez la configuration de l'envoi d'e-mails."]);
        }

        return back()->with('success', "{$sent} invitation(s) envoyée(s).");
    }

    /** A token we created (uuid + extension) whose file still exists, or null. */
    private function token(mixed $token): ?string
    {
        return is_string($token)
            && preg_match('/^[0-9a-f-]{36}\.(xlsx|xls|csv)$/', $token)
            && Storage::disk(EmployeeImportRun::DISK)->exists($this->directory().'/'.$token) ? $token : null;
    }

    /**
     * Runs $callback with a local copy of the uploaded file (PhpSpreadsheet
     * needs a real path), then deletes the copy.
     *
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T
     */
    private function withFile(string $token, callable $callback): mixed
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'import-'.$token;
        file_put_contents($path, Storage::disk(EmployeeImportRun::DISK)->get($this->directory().'/'.$token));

        try {
            return $callback($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * The current company's waiting files: a token only works inside the
     * company that uploaded it.
     */
    private function directory(): string
    {
        return app(CurrentCompany::class)->storagePath(EmployeeImportRun::DIRECTORY);
    }

    /** Session key (no dot, which would nest it) of an uploaded file's own name. */
    private function nameKey(string $token): string
    {
        return 'import-name-'.Str::before($token, '.');
    }
}
