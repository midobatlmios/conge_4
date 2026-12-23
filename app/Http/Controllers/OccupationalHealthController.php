<?php

namespace App\Http\Controllers;

use App\Enums\AccidentKind;
use App\Enums\FitnessResult;
use App\Enums\VisitKind;
use App\Models\MedicalVisit;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Models\WorkAccident;
use App\Notifications\AppNotice;
use App\Services\OccupationalHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Occupational health (roadmap 7.7), role:admin,rh routes: medical visits due,
 * booked and done, and workplace accidents with their declarations. Health
 * data (loi 09-08): HR only, each change logged, nothing about one's own.
 */
class OccupationalHealthController extends Controller
{
    public function __construct(private OccupationalHealth $health) {}

    public function index(Request $request): Response
    {
        $viewer = $request->user();
        PersonalDataAccess::record($viewer, null, 'health', 'Liste des visites et des accidents');

        return Inertia::render('Admin/OccupationalHealth', [
            'due' => $this->health->due(),
            'unknown' => $this->health->unknown(),
            'visits' => MedicalVisit::with(['user:id,name', 'files'])->where('user_id', '!=', $viewer->id)
                ->orderByRaw('done_on is not null')->orderBy('planned_on')->orderByDesc('done_on')->limit(200)->get()->map->present(),
            'accidents' => WorkAccident::with(['user:id,name', 'files'])->where('user_id', '!=', $viewer->id)
                ->latest('occurred_at')->get()->map->present(),
            'people' => User::active()->whereKeyNot($viewer->id)->orderBy('name')->get(['id', 'name']),
            'visitKinds' => VisitKind::options(),
            'results' => FitnessResult::options(),
            'accidentKinds' => AccidentKind::options(),
            'employee' => $request->integer('employe') ?: null,
        ]);
    }

    public function storeVisit(Request $request): RedirectResponse
    {
        $visit = new MedicalVisit($this->validateVisit($request, withEmployee: true) + ['created_by' => $request->user()->id]);
        $this->authorizeRecord($request, $visit);
        $this->saveVisit($request, $visit);

        return back()->with('success', $visit->done_on ? 'Visite enregistrée.' : 'Rendez-vous enregistré : l\'employé est prévenu.');
    }

    public function updateVisit(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->authorizeRecord($request, $visit);
        $visit->fill($this->validateVisit($request));
        $this->saveVisit($request, $visit);

        return back()->with('success', 'Visite enregistrée.');
    }

    public function destroyVisit(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->authorizeRecord($request, $visit);
        $visit->delete();
        $this->log($request, $visit, 'suppression');

        return back()->with('success', 'Visite supprimée.');
    }

    public function storeAccident(Request $request): RedirectResponse
    {
        $accident = new WorkAccident($this->validateAccident($request, withEmployee: true) + ['created_by' => $request->user()->id]);
        $this->authorizeRecord($request, $accident);
        $accident->save();
        $this->log($request, $accident, 'enregistrement');

        $due = Carbon::parse($accident->steps()[0]['due_on'])->format('d/m/Y');

        return back()->with('success', $accident->insurer_declared_on ? 'Accident enregistré.' : __("Accident enregistré : à déclarer à l'assureur avant le :date.", ['date' => $due]));
    }

    public function updateAccident(Request $request, WorkAccident $accident): RedirectResponse
    {
        $this->authorizeRecord($request, $accident);
        $accident->update($this->validateAccident($request));
        $this->log($request, $accident, 'modification');

        return back()->with('success', 'Accident enregistré.');
    }

    public function destroyAccident(Request $request, WorkAccident $accident): RedirectResponse
    {
        $this->authorizeRecord($request, $accident);
        $accident->delete();
        $this->log($request, $accident, 'suppression');

        return back()->with('success', 'Accident supprimé.');
    }

    /** Fills the next due date when HR left it empty, and tells the employee about a new appointment. */
    private function saveVisit(Request $request, MedicalVisit $visit): void
    {
        if ($visit->done_on && ! $visit->next_due_on) {
            $visit->next_due_on = $this->health->nextAfter($visit->user, $visit->done_on);
        }
        $booked = ! $visit->done_on && $visit->isDirty('planned_on');
        $visit->save();
        $this->log($request, $visit, $visit->done_on ? 'visite faite' : 'rendez-vous');

        if ($booked && $visit->user->isActive()) {
            $visit->user->notify(new AppNotice('Visite médicale du travail le :date.', ['date' => $visit->planned_on->format('d/m/Y')]));
        }
    }

    private function authorizeRecord(Request $request, MedicalVisit|WorkAccident $record): void
    {
        abort_unless($record->canBeHandledBy($request->user()), 403);
    }

    private function log(Request $request, MedicalVisit|WorkAccident $record, string $step): void
    {
        PersonalDataAccess::record($request->user(), $record->user, 'health', "{$record->accessLabel()} : {$step}");
    }

    /** @return array<string, mixed> */
    private function validateVisit(Request $request, bool $withEmployee = false): array
    {
        $validated = $request->validate([
            ...($withEmployee ? ['user_id' => ['required', 'integer', User::existsInCompany()]] : []),
            'kind' => ['required', Rule::enum(VisitKind::class)],
            'planned_on' => ['nullable', 'required_without:done_on', 'date'],
            'done_on' => ['nullable', 'date', 'before_or_equal:today'],
            'doctor' => ['nullable', 'string', 'max:150'],
            'result' => ['nullable', 'required_with:done_on', Rule::enum(FitnessResult::class)],
            'restrictions' => ['nullable', 'string', 'max:1000'],
            'next_due_on' => ['nullable', 'date', 'after:done_on'],
        ], [
            'planned_on.required_without' => 'Indiquez la date du rendez-vous ou celle de la visite.',
            'result.required_with' => "Indiquez la conclusion de la fiche d'aptitude.",
        ], [
            'user_id' => 'employé', 'kind' => 'type de visite', 'planned_on' => 'rendez-vous', 'done_on' => 'date de la visite', 'doctor' => 'médecin',
            'result' => 'aptitude', 'restrictions' => 'aménagements', 'next_due_on' => 'prochaine visite',
        ]);

        // No result before the visit took place.
        return filled($validated['done_on'] ?? null) ? $validated : [...$validated, 'result' => null, 'restrictions' => null, 'next_due_on' => null];
    }

    /** @return array<string, mixed> */
    private function validateAccident(Request $request, bool $withEmployee = false): array
    {
        return $request->validate([
            ...($withEmployee ? ['user_id' => ['required', 'integer', User::existsInCompany()]] : []),
            'kind' => ['required', Rule::enum(AccidentKind::class)],
            'occurred_at' => ['required', 'date', 'before_or_equal:tomorrow'],
            'place' => ['required', 'string', 'max:200'],
            'circumstances' => ['required', 'string', 'max:5000'],
            'injuries' => ['nullable', 'string', 'max:1000'],
            'witnesses' => ['nullable', 'string', 'max:300'],
            'reported_on' => ['required', 'date', 'before_or_equal:today', $this->notBeforeAccident($request)],
            'insurer' => ['nullable', 'string', 'max:150'],
            'claim_number' => ['nullable', 'string', 'max:100'],
            'insurer_declared_on' => ['nullable', 'date', 'before_or_equal:today', $this->notBeforeAccident($request)],
            'labour_declared_on' => ['nullable', 'date', 'before_or_equal:today', $this->notBeforeAccident($request)],
            'certificate_received_on' => ['nullable', 'required_with:certificate_sent_on', 'date', 'before_or_equal:today', $this->notBeforeAccident($request)],
            'certificate_sent_on' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:certificate_received_on'],
            'stop_from' => ['nullable', 'required_with:stop_to', 'date', $this->notBeforeAccident($request)],
            'stop_to' => ['nullable', 'date', 'after_or_equal:stop_from'],
            'healed_on' => ['nullable', 'date', $this->notBeforeAccident($request)],
        ], [], [
            'user_id' => 'employé', 'kind' => 'type', 'occurred_at' => "date et heure de l'accident", 'place' => 'lieu', 'circumstances' => 'circonstances',
            'injuries' => 'lésions', 'witnesses' => 'témoins', 'reported_on' => "date où l'employeur a été informé", 'insurer' => 'assureur', 'claim_number' => 'numéro de dossier',
            'insurer_declared_on' => "déclaration à l'assureur", 'labour_declared_on' => "information de la direction de l'emploi",
            'certificate_received_on' => 'réception du certificat', 'certificate_sent_on' => 'envoi du certificat',
            'stop_from' => "début de l'arrêt", 'stop_to' => "fin de l'arrêt", 'healed_on' => 'guérison ou consolidation',
        ]);
    }

    /** Compares days: occurred_at also holds the time. */
    private function notBeforeAccident(Request $request): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request) {
            $occurred = strtotime((string) $request->input('occurred_at'));
            if ($occurred && strtotime((string) $value) < strtotime(date('Y-m-d', $occurred))) {
                $fail("Le champ :attribute ne peut pas être avant l'accident.");
            }
        };
    }
}
