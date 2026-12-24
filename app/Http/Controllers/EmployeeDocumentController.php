<?php

namespace App\Http\Controllers;

use App\Enums\DocumentCategory;
use App\Models\EmployeeDocument;
use App\Models\EmployeeDocumentVersion;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The employee document folder. Admin and RH add, edit, replace and remove
 * documents (not in their own folder: another HR person does), Paie reads every folder, and the
 * employee reads their own (Paramètres → Mes documents), without
 * the files replaced since (those are in their data export).
 */
class EmployeeDocumentController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403);
        $validated = $this->validated($request, [...$this->detailRules(), ...$this->fileRules()]);

        $document = EmployeeDocument::create([
            ...$this->details($validated),
            ...$this->storedFile($request, $user->id),
            'user_id' => $user->id,
            'document_date' => $validated['document_date'] ?? null,
            'expires_on' => $validated['expires_on'] ?? null,
        ]);
        PersonalDataAccess::record($request->user(), $user, 'add_document', $document->label());

        return back()->with('success', 'Document ajouté au dossier.');
    }

    /** Title, type, dates and tags; the file stays. */
    public function update(Request $request, EmployeeDocument $document): RedirectResponse
    {
        abort_if($document->user_id === $request->user()->id, 403);
        $validated = $this->validated($request, $this->detailRules());

        $document->update([
            ...$this->details($validated),
            'document_date' => $validated['document_date'] ?? null,
            'expires_on' => $validated['expires_on'] ?? null,
        ]);
        PersonalDataAccess::record($request->user(), $document->user, 'edit_document', $document->label());

        return back()->with('success', 'Document modifié.');
    }

    /** A newer file, with its own dates; the one before is kept. */
    public function replace(Request $request, EmployeeDocument $document): RedirectResponse
    {
        abort_if($document->user_id === $request->user()->id, 403);
        $validated = $this->validated($request, [...array_intersect_key($this->detailRules(), ['document_date' => 1, 'expires_on' => 1]), ...$this->fileRules()]);

        $document->replaceFile([
            ...$this->storedFile($request, $document->user_id),
            'document_date' => $validated['document_date'] ?? null,
            'expires_on' => $validated['expires_on'] ?? null,
        ]);
        PersonalDataAccess::record($request->user(), $document->user, 'replace_document', "{$document->label()} (version {$document->version})");

        return back()->with('success', 'Nouvelle version enregistrée. L\'ancien fichier est conservé.');
    }

    /** @return array<string, mixed> */
    private function detailRules(): array
    {
        return [
            'category' => ['required', Rule::enum(DocumentCategory::class)],
            'title' => ['nullable', 'string', 'max:150'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'tags' => ['nullable', 'array', 'max:'.EmployeeDocument::MAX_TAGS],
            'tags.*' => ['string', 'max:30'],
        ];
    }

    /** @return array<string, mixed> */
    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'mimes:'.implode(',', config('conge.document_mimes')), 'max:'.config('conge.employee_document_max_kb')]];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $rules): array
    {
        return $request->validate($rules, [
            'file.required' => 'Choisissez un fichier.',
            'file.mimes' => 'Le document doit être un PDF ou une image (JPG, PNG).',
            'file.max' => 'Le document ne doit pas dépasser '.(config('conge.employee_document_max_kb') / 1024).' Mo.',
            'tags.max' => 'Pas plus de '.EmployeeDocument::MAX_TAGS.' étiquettes par document.',
            'tags.*.max' => 'Une étiquette ne doit pas dépasser 30 caractères.',
        ], [
            'category' => 'type de document',
            'title' => 'intitulé',
            'document_date' => 'date du document',
            'expires_on' => "date d'expiration",
            'tags' => 'étiquettes',
            'file' => 'fichier',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function details(array $validated): array
    {
        return ['category' => $validated['category'], 'title' => $validated['title'] ?? null, 'tags' => EmployeeDocument::cleanTags($validated['tags'] ?? [])];
    }

    /** @return array{path: string, original_name: string, mime_type: string, size: int, uploaded_by: int} */
    private function storedFile(Request $request, int $userId): array
    {
        /** @var UploadedFile $file validated just before */
        $file = $request->file('file');

        return [
            'uploaded_by' => $request->user()->id,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            // Random file name: the original one never reaches the disk.
            'path' => (string) $file->storeAs(
                app(CurrentCompany::class)->storagePath("employee-documents/{$userId}"),
                Str::uuid().'.'.strtolower($file->getClientOriginalExtension()),
                EmployeeDocument::DISK,
            ),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => (int) $file->getSize(),
        ];
    }

    /** Opens the file in the browser (PDF, image) under its original name. */
    public function show(Request $request, EmployeeDocument $document): StreamedResponse
    {
        $viewer = $request->user();
        abort_unless($viewer->canViewHr() || $document->user_id === $viewer->id, 403);
        PersonalDataAccess::record($viewer, $document->user, 'open_document', $document->label());

        return $this->open($document);
    }

    /** A file replaced since: HR and Paie only. */
    public function showVersion(Request $request, EmployeeDocumentVersion $version): StreamedResponse
    {
        abort_unless($request->user()->canViewHr(), 403);
        PersonalDataAccess::record($request->user(), $version->document->user, 'open_document', "{$version->document->label()} (version {$version->version})");

        return $this->open($version);
    }

    /** Only a replaced file: the current one goes with its document. */
    public function destroyVersion(Request $request, EmployeeDocumentVersion $version): RedirectResponse
    {
        $document = $version->document;
        abort_if($document->user_id === $request->user()->id, 403);

        $version->delete();
        PersonalDataAccess::record($request->user(), $document->user, 'delete_document', "{$document->label()} (version {$version->version})");

        return back()->with('success', 'Ancienne version supprimée.');
    }

    private function open(EmployeeDocument|EmployeeDocumentVersion $file): StreamedResponse
    {
        return Storage::disk(EmployeeDocument::DISK)->response(
            $file->path,
            $file->original_name,
            ['Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function destroy(Request $request, EmployeeDocument $document): RedirectResponse
    {
        abort_if($document->user_id === $request->user()->id, 403);

        $document->delete();
        PersonalDataAccess::record($request->user(), $document->user, 'delete_document', $document->label());

        return back()->with('success', 'Document supprimé du dossier.');
    }

    /** The signed-in employee's own folder, read-only. */
    public function own(Request $request): Response
    {
        return Inertia::render('settings/documents', [
            'documents' => self::folder($request->user()),
        ]);
    }

    /**
     * An employee's documents, newest first, as the pages show them.
     *
     * @param  bool  $withVersions  Also the files replaced since (HR and Paie).
     * @return list<array<string, mixed>>
     */
    public static function folder(User $user, bool $withVersions = false): array
    {
        return $user->documents()
            ->with(['uploader:id,name', ...($withVersions ? ['versions.uploader:id,name'] : [])])
            ->latest('file_added_at')->latest('id')
            ->get()
            ->map(fn (EmployeeDocument $document) => [
                ...$document->present(),
                'uploaded_by' => $document->uploader?->name,
                'versions' => $withVersions ? $document->versions->map(fn (EmployeeDocumentVersion $version) => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'original_name' => $version->original_name,
                    'size' => $version->size,
                    'document_date' => $version->document_date?->toDateString(),
                    'expires_on' => $version->expires_on?->toDateString(),
                    'added_on' => $version->added_at?->toDateString(),
                    'added_by' => $version->uploader?->name,
                    'replaced_on' => $version->created_at?->toDateString(),
                ])->all() : [],
            ])
            ->all();
    }
}
