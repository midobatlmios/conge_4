<?php

namespace App\Http\Controllers;

use App\Enums\HearingOutcome;
use App\Enums\LeaveStatus;
use App\Enums\Role;
use App\Enums\Sanction;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\DisciplinaryCase;
use App\Models\PersonalDataAccess;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Disciplinary records (roadmap 7.5), role:admin,rh routes: open a case, call
 * the employee, hear them, decide, give them the decision. Each step keeps
 * its date and has its PDF. What the law requires is enforced when it makes
 * the sanction void (no hearing, more than 8 days of suspension); a missed
 * deadline is recorded as it happened and shown (DisciplinaryCase::warnings()).
 */
class DisciplinaryController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        return Inertia::render('Admin/Discipline', [
            'cases' => DisciplinaryCase::visibleTo($viewer)->with('user:id,name')->latest('id')->get()->map->summary(),
            'people' => User::active()->whereKeyNot($viewer->id)
                ->when(! $viewer->isAdmin(), fn ($query) => $query->where('role', Role::User))
                ->orderBy('name')->get(['id', 'name']),
            'sanctions' => Sanction::options(),
            'employee' => $request->integer('employe') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', User::existsInCompany()],
            ...$this->factRules(),
        ], [], $this->names());

        $employee = User::findOrFail($validated['user_id']);
        $case = (new DisciplinaryCase)->forceFill(['user_id' => $employee->id])->setRelation('user', $employee);
        abort_unless($case->canBeHandledBy($request->user()), 403);

        $case->fill($validated + ['created_by' => $request->user()->id])->refreshRank();
        $case->save();
        $this->log($request, $case, 'ouverture');

        return redirect()->route('admin.discipline.show', $case)->with('success', __('Dossier :number ouvert.', ['number' => $case->number]));
    }

    public function show(Request $request, DisciplinaryCase $case): Response
    {
        $this->authorizeCase($request, $case);
        $this->log($request, $case, 'consultation');

        return Inertia::render('Admin/DisciplinaryCase', [
            'case' => $case->load(['user:id,name,job_title,role', 'files'])->present(),
            // Art. 38: sanctions are graduated within the year.
            'history' => $case->previousSanctions()->with('user:id,name')->oldest('notified_on')->get()->map->summary(),
            'sanctions' => Sanction::options(),
            'outcomes' => HearingOutcome::options(),
            'maxSuspensionDays' => config('discipline.suspension_max_days'),
            'companyMissing' => CompanySetting::current()->missingRequired(),
        ]);
    }

    /** The facts and the sanction considered, until the decision is taken. */
    public function update(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeStep($request, $case);
        $this->refuseWhen($case->decided_on !== null, 'La décision est prise : les faits ne changent plus.');

        $case->fill($request->validate($this->factRules(), [], $this->names()))->refreshRank();
        $case->save();
        $this->log($request, $case, 'modification des faits');

        return back()->with('success', 'Dossier enregistré.');
    }

    /** Date, time and place of the hearing: the convocation can then be printed. */
    public function convoke(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeStep($request, $case);
        $this->refuseWhen($case->decided_on !== null, 'La décision est déjà prise.');

        $case->update($request->validate([
            'convoked_on' => ['required', 'date', 'after_or_equal:'.$case->noticed_on->toDateString()],
            'hearing_at' => ['required', 'date', 'after_or_equal:convoked_on'],
            'hearing_place' => ['required', 'string', 'max:150'],
        ], [], $this->names()));
        $this->log($request, $case, 'convocation');

        return back()->with('success', 'Convocation enregistrée : imprimez-la et faites-la signer.');
    }

    /** What happened at the hearing (art. 62): the minutes can then be printed. */
    public function hear(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeStep($request, $case);
        $this->refuseWhen($case->decided_on !== null, 'La décision est déjà prise.');

        $case->update($request->validate([
            'hearing_outcome' => ['required', Rule::enum(HearingOutcome::class)],
            'hearing_held_on' => ['required', 'date', 'after_or_equal:'.$case->noticed_on->toDateString(), 'before_or_equal:today'],
            'staff_representative' => ['nullable', 'string', 'max:150'],
            'minutes' => ['nullable', 'required_if:hearing_outcome,'.HearingOutcome::Held->value, 'string', 'max:10000'],
            'inspector_on' => ['nullable', 'date'],
        ], ['minutes.required_if' => "Notez les explications de l'employé : elles figurent dans le procès-verbal."], $this->names()));
        $this->log($request, $case, 'entretien');

        return back()->with('success', 'Entretien enregistré.');
    }

    /** The written decision. Refused without the hearing the sanction requires (art. 37 and 62). */
    public function decide(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeStep($request, $case);
        $suspension = $case->sanction === Sanction::Suspension;

        $validated = $request->validate([
            'decided_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.($case->hearing_held_on ?? $case->noticed_on)->toDateString()],
            'grounds' => ['required', 'string', 'max:5000'],
            'suspension_from' => [$suspension ? 'required' : 'exclude', 'date', 'after_or_equal:decided_on'],
            'suspension_days' => [$suspension ? 'required' : 'exclude', 'integer', 'min:1', 'max:'.config('discipline.suspension_max_days')],
        ], ['suspension_days.max' => 'Une mise à pied ne dépasse pas :max jours (article 37 du Code du travail).'], $this->names());

        // Another reprimand may have been given since the case was opened.
        $case->decided_on = Carbon::parse($validated['decided_on']);
        $case->refreshRank();
        $this->refuseWhen(
            $case->needsHearing() && $case->hearing_outcome === null,
            "L'employé doit d'abord être entendu : l'article 62 du Code du travail s'applique à cette sanction.",
            'decided_on',
        );

        $case->grounds = $validated['grounds'];
        if ($suspension) {
            $from = Carbon::parse($validated['suspension_from']);
            $to = $from->copy()->addDays((int) $validated['suspension_days'] - 1);
            $this->refuseWhen(
                Demande::overlapping($case->user_id, $from->toDateString(), $to->toDateString())->whereIn('etat', LeaveStatus::booked())->exists(),
                "L'employé est en congé pendant ces dates : choisissez une autre période.",
                'suspension_from',
            );
            $case->fill(['suspension_from' => $from, 'suspension_to' => $to]);
        }
        $case->save();
        $this->log($request, $case, 'décision');

        return back()->with('success', 'Décision enregistrée : imprimez-la et remettez-la sous 48 heures.');
    }

    /** The day and the way the employee received the decision (art. 63): the case is complete. */
    public function notify(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeStep($request, $case);
        $this->refuseWhen($case->decided_on === null, "La décision n'est pas encore prise.");

        $case->update($request->validate([
            'notified_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$case->decided_on->toDateString()],
            'notified_by' => ['required', Rule::in(['main', 'lettre'])],
            'notification_reference' => ['nullable', 'string', 'max:100'],
        ], [], $this->names()));
        $this->log($request, $case, 'décision remise');

        return back()->with('success', 'Remise de la décision enregistrée : dossier complet.');
    }

    /** Drops a case without a sanction, or cancels a sanction: kept, but no longer counted. */
    public function close(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeCase($request, $case);
        $this->refuseWhen($case->closed_on !== null, 'Ce dossier est déjà clos.');

        $validated = $request->validate(['closed_reason' => ['required', 'string', 'max:500']], [], $this->names());
        $case->update($validated + ['closed_on' => today()]);
        $this->log($request, $case, $case->notified_on ? 'sanction annulée' : 'classement sans suite');

        return back()->with('success', $case->notified_on ? 'Sanction annulée.' : 'Dossier classé sans suite.');
    }

    /** An input mistake. A sanction the employee received is cancelled, not erased. */
    public function destroy(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        $this->authorizeCase($request, $case);
        $this->refuseWhen($case->notified_on !== null, "L'employé a reçu cette sanction : annulez-la plutôt que de la supprimer.");

        $case->delete();
        $this->log($request, $case, 'suppression');

        return redirect()->route('admin.discipline.index')->with('success', __('Dossier :number supprimé.', ['number' => $case->number]));
    }

    public function convocationPdf(Request $request, DisciplinaryCase $case): HttpResponse
    {
        abort_if($case->hearing_at === null, 404);

        return $this->pdf($request, $case, 'pdf.disciplinary-convocation', 'convocation');
    }

    public function minutesPdf(Request $request, DisciplinaryCase $case): HttpResponse
    {
        abort_if($case->hearing_outcome === null, 404);

        return $this->pdf($request, $case, 'pdf.disciplinary-minutes', 'proces-verbal');
    }

    public function decisionPdf(Request $request, DisciplinaryCase $case): HttpResponse
    {
        abort_if($case->decided_on === null, 404);

        return $this->pdf($request, $case, 'pdf.disciplinary-decision', 'decision');
    }

    private function pdf(Request $request, DisciplinaryCase $case, string $view, string $name): HttpResponse
    {
        $this->authorizeCase($request, $case);
        $company = CompanySetting::current();
        $missing = $company->missingRequired();
        abort_if($missing !== [], 422, 'À compléter dans « Entreprise » : '.implode(', ', $missing).'.');
        PersonalDataAccess::record($request->user(), $case->user, 'disciplinary_file', "Dossier {$case->number} : {$name}");

        return Pdf::loadView($view, [
            'company' => $company->only(CompanySetting::FIELDS),
            'logo' => $company->logoDataUri(),
            'case' => $case,
            'employee' => [
                'civility' => $case->user->profile?->gender?->title(),
                'name' => $case->user->name,
                'matricule' => $case->user->matricule,
                'job_title' => $case->user->job_title,
            ],
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->stream(strtolower($case->number)."-{$name}.pdf");
    }

    private function authorizeCase(Request $request, DisciplinaryCase $case): void
    {
        abort_unless($case->canBeHandledBy($request->user()), 403);
    }

    /** A step of a case under way: not closed, and the decision not given yet. */
    private function authorizeStep(Request $request, DisciplinaryCase $case): void
    {
        $this->authorizeCase($request, $case);
        $this->refuseWhen($case->closed_on !== null, 'Ce dossier est clos.');
        $this->refuseWhen($case->notified_on !== null, "L'employé a reçu la décision : le dossier ne change plus.");
    }

    private function refuseWhen(bool $condition, string $message, string $field = 'case'): void
    {
        if ($condition) {
            throw ValidationException::withMessages([$field => __($message)]);
        }
    }

    private function log(Request $request, DisciplinaryCase $case, string $step): void
    {
        PersonalDataAccess::record($request->user(), $case->user, 'disciplinary', "Dossier {$case->number} : {$step}");
    }

    /** @return array<string, mixed> */
    private function factRules(): array
    {
        return [
            'sanction' => ['required', Rule::enum(Sanction::class)],
            'facts_on' => ['required', 'date', 'before_or_equal:today'],
            'noticed_on' => ['required', 'date', 'after_or_equal:facts_on', 'before_or_equal:today'],
            'facts' => ['required', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return [
            'user_id' => 'employé', 'sanction' => 'sanction envisagée', 'facts_on' => 'date des faits', 'noticed_on' => 'date de constatation', 'facts' => 'faits',
            'convoked_on' => 'date de la convocation', 'hearing_at' => "date de l'entretien", 'hearing_place' => 'lieu',
            'hearing_outcome' => 'déroulement', 'hearing_held_on' => "date de l'entretien", 'staff_representative' => 'délégué ou représentant syndical',
            'minutes' => "explications de l'employé", 'inspector_on' => "saisine de l'inspecteur du travail",
            'decided_on' => 'date de la décision', 'grounds' => 'motifs', 'suspension_from' => 'début de la mise à pied', 'suspension_days' => 'durée',
            'notified_on' => 'date de remise', 'notified_by' => 'mode de remise', 'notification_reference' => 'référence', 'closed_reason' => 'motif',
        ];
    }
}
