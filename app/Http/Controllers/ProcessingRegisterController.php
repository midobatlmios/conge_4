<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\PersonalDataAccess;
use App\Models\ProcessingActivity;
use App\Services\ProcessingRegisterWorkbook;
use App\Support\SupportSession;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The register of processing activities (loi 09-08), role:admin: read, corrected, exported to PDF and Excel. */
class ProcessingRegisterController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/ProcessingRegister', [
            'activities' => ProcessingActivity::register()->map(fn (ProcessingActivity $activity) => $activity->present()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $activity = ProcessingActivity::create($this->validated($request));
        $this->log($request, "Registre : ajout de « {$activity->name} »");

        return back()->with('success', 'Traitement ajouté au registre.');
    }

    public function update(Request $request, ProcessingActivity $activity): RedirectResponse
    {
        $activity->update($this->validated($request));
        $this->log($request, "Registre : modification de « {$activity->name} »");

        return back()->with('success', 'Traitement enregistré.');
    }

    public function destroy(Request $request, ProcessingActivity $activity): RedirectResponse
    {
        $activity->delete();
        $this->log($request, "Registre : suppression de « {$activity->name} »");

        return back()->with('success', 'Traitement retiré du registre.');
    }

    public function pdf(): \Illuminate\Http\Response
    {
        $company = CompanySetting::current();

        return Pdf::loadView('pdf.processing-register', [
            'activities' => ProcessingActivity::register(), 'company' => $company, 'logo' => $company->logoDataUri(),
        ])->setPaper('a4')->download('registre-traitements-'.today()->format('Y-m-d').'.pdf');
    }

    /** With who accepted which version of the notice: names, so not during a support visit. */
    public function excel(ProcessingRegisterWorkbook $workbook): BinaryFileResponse
    {
        abort_if(SupportSession::active(), 403);

        return response()->download($workbook->toXlsx(), 'registre-traitements-'.today()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    private function log(Request $request, string $detail): void
    {
        PersonalDataAccess::record($request->user(), null, 'privacy_settings', $detail);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $text = ['required', 'string', 'max:2000'];

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'purpose' => $text, 'legal_basis' => $text, 'people' => $text, 'data' => $text, 'recipients' => $text, 'security' => $text,
            'retention' => ['nullable', 'string', 'max:2000'],
            'transfers' => ['nullable', 'string', 'max:2000'],
            'sensitive' => ['required', 'boolean'],
            'cndp_number' => ['nullable', 'string', 'max:50'],
            'cndp_filed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], [
            'name' => 'nom', 'purpose' => 'finalité', 'legal_basis' => 'base légale', 'people' => 'personnes concernées', 'data' => 'données', 'recipients' => 'destinataires',
            'security' => 'sécurité', 'retention' => 'durée de conservation', 'transfers' => 'transferts', 'cndp_number' => 'n° de récépissé', 'cndp_filed_on' => 'date de la demande',
        ]);
    }
}
