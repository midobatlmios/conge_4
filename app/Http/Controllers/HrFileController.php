<?php

namespace App\Http\Controllers;

use App\Models\DisciplinaryCase;
use App\Models\EquipmentHandover;
use App\Models\HrFile;
use App\Models\MedicalVisit;
use App\Models\PersonalDataAccess;
use App\Models\WorkAccident;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files HR attaches to a disciplinary case, an equipment handover, a medical
 * visit or an accident (role:admin,rh routes): signed copies, certificates.
 * The record itself says who may handle it.
 */
class HrFileController extends Controller
{
    public function storeForCase(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        return $this->store($request, $case);
    }

    public function storeForHandover(Request $request, EquipmentHandover $handover): RedirectResponse
    {
        return $this->store($request, $handover);
    }

    public function storeForVisit(Request $request, MedicalVisit $visit): RedirectResponse
    {
        return $this->store($request, $visit);
    }

    public function storeForAccident(Request $request, WorkAccident $accident): RedirectResponse
    {
        return $this->store($request, $accident);
    }

    /** Opens the file in the browser under its original name. */
    public function show(Request $request, HrFile $file): StreamedResponse
    {
        $record = $this->record($request, $file);
        PersonalDataAccess::record($request->user(), $record->user, $record->accessAction().'_file', "{$record->accessLabel()} : ".($file->title ?: $file->original_name));

        return Storage::disk(HrFile::DISK)->response(
            $file->path,
            $file->original_name,
            ['Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function destroy(Request $request, HrFile $file): RedirectResponse
    {
        $record = $this->record($request, $file);
        $file->delete();
        $this->log($request, $record, 'Fichier supprimé : '.($file->title ?: $file->original_name));

        return back()->with('success', 'Fichier supprimé.');
    }

    /** @param  DisciplinaryCase|EquipmentHandover|MedicalVisit|WorkAccident  $record */
    private function store(Request $request, Model $record): RedirectResponse
    {
        abort_unless($record->canBeHandledBy($request->user()), 403);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:'.implode(',', config('conge.document_mimes')), 'max:'.config('conge.employee_document_max_kb')],
        ], [
            'file.required' => 'Choisissez un fichier.',
            'file.mimes' => 'Le document doit être un PDF ou une image (JPG, PNG).',
            'file.max' => 'Le document ne doit pas dépasser '.(config('conge.employee_document_max_kb') / 1024).' Mo.',
        ], ['title' => 'intitulé', 'file' => 'fichier']);

        $upload = $request->file('file');
        $file = $record->files()->create([
            'title' => $validated['title'] ?? null,
            'original_name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            // Random file name: the original one never reaches the disk.
            'path' => $upload->storeAs(
                app(CurrentCompany::class)->storagePath('hr-files'),
                Str::uuid().'.'.strtolower($upload->getClientOriginalExtension()),
                HrFile::DISK,
            ),
            'mime_type' => $upload->getMimeType() ?? 'application/octet-stream',
            'size' => $upload->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
        $this->log($request, $record, 'Fichier ajouté : '.($file->title ?: $file->original_name));

        return back()->with('success', 'Fichier ajouté.');
    }

    /** The record the file belongs to, when this person may handle it. */
    private function record(Request $request, HrFile $file): DisciplinaryCase|EquipmentHandover|MedicalVisit|WorkAccident
    {
        $record = $file->attachable;
        abort_unless(
            ($record instanceof DisciplinaryCase || $record instanceof EquipmentHandover || $record instanceof MedicalVisit || $record instanceof WorkAccident)
                && $record->canBeHandledBy($request->user()),
            403,
        );

        return $record;
    }

    private function log(Request $request, DisciplinaryCase|EquipmentHandover|MedicalVisit|WorkAccident $record, string $detail): void
    {
        // Equipment is not personal data worth a log line; opening its files is.
        if (! $record instanceof EquipmentHandover) {
            PersonalDataAccess::record($request->user(), $record->user, $record->accessAction(), "{$record->accessLabel()} : {$detail}");
        }
    }
}
