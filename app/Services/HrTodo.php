<?php

namespace App\Services;

use App\Enums\AttestationStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\EmploymentContractController;
use App\Models\Attestation;
use App\Models\Demande;
use App\Models\DisciplinaryCase;
use App\Models\EmployeeDocument;
use App\Models\EquipmentAssignment;
use App\Models\User;
use App\Models\WorkAccident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What HR has to act on: shared by the overview page and the daily reminder.
 */
class HrTodo
{
    public function __construct(
        private readonly LeaveCalculator $calculator,
        private readonly OccupationalHealth $health,
    ) {}

    /**
     * Sick leave of 4+ calendar days whose CNSS dossier is not filed yet, the closest deadline first.
     *
     * @param  EloquentCollection<int, User>  $employees
     * @return list<array<string, mixed>>
     */
    public function cnss(EloquentCollection $employees): array
    {
        $names = $employees->pluck('name', 'id');

        return Demande::query()
            ->where('type_conge', LeaveType::Sick)
            ->whereNotIn('etat', LeaveStatus::inactive())
            ->whereNull('cnss_filed_on')
            ->whereIn('user_id', $employees->modelKeys())
            ->orderBy('date_debut')
            ->get()
            ->filter(fn (Demande $leave) => $leave->needsCnssFiling())
            ->map(fn (Demande $leave) => [
                'id' => $leave->id,
                'user_id' => $leave->user_id,
                'name' => $names[$leave->user_id],
                'start' => Carbon::parse($leave->date_debut)->toDateString(),
                'end' => Carbon::parse($leave->date_fin)->toDateString(),
                'calendar_days' => $leave->calendar_days,
                'deadline' => $leave->cnssDeadline()->toDateString(),
                'overdue' => $leave->cnssDeadline()->lt(today()),
            ])
            ->values()
            ->all();
    }

    /**
     * Requests waiting for HR for at least $days working days: validated by the
     * manager, without a manager, or sick leave (declared straight to HR).
     *
     * @return Collection<int, Demande>
     */
    public function waitingForHr(int $days): Collection
    {
        return Demande::with('user:id,name,manager_id,deactivated_at', 'user.manager:id,deactivated_at')
            ->whereIn('etat', LeaveStatus::awaiting())
            ->orderBy('date_debut')
            ->get()
            ->filter(function (Demande $demande) use ($days) {
                $atHr = $demande->etat === LeaveStatus::ManagerApproved
                    || $demande->type_conge->isDeclared()
                    || ! $demande->user?->approvingManager();

                return $atHr && $this->waitingDays($demande) >= $days;
            })
            ->values();
    }

    /**
     * Requests waiting for each manager for at least $days working days, by manager id.
     *
     * @return Collection<array-key, covariant Collection<int, Demande>>
     */
    public function waitingForManagers(int $days): Collection
    {
        return Demande::with('user:id,name,manager_id', 'user.manager:id,name,email,deactivated_at')
            ->where('etat', LeaveStatus::Pending)
            ->orderBy('date_debut')
            ->get()
            ->filter(fn (Demande $demande) => ! $demande->type_conge->isDeclared()
                && $demande->user?->approvingManager()
                && $this->waitingDays($demande) >= $days)
            ->groupBy(fn (Demande $demande) => $demande->user->manager_id);
    }

    /** @return Collection<int, Demande> Accepted leave whose employee asked to cancel. */
    public function cancellations(): Collection
    {
        return Demande::with('user:id,name')->where('etat', LeaveStatus::CancellationRequested)->orderBy('date_debut')->get();
    }

    /** @return Collection<int, Attestation> */
    public function attestations(): Collection
    {
        return Attestation::with('user:id,name')->where('status', AttestationStatus::Requested)->oldest()->get();
    }

    /**
     * @param  EloquentCollection<int, User>  $employees  active, with their contracts loaded
     * @return list<array<string, mixed>>
     */
    public function contracts(EloquentCollection $employees): array
    {
        return EmploymentContractController::alerts($employees);
    }

    /** @return Collection<int, EmployeeDocument> */
    public function documents(EloquentCollection $employees): Collection
    {
        return EmployeeDocument::needsRenewal()->whereIn('user_id', $employees->modelKeys())->with('user:id,name')->orderBy('expires_on')->get();
    }

    /**
     * Legal deadlines and follow-ups of the HR administration modules (7.5 to
     * 7.7) for this person, the most urgent first: accident declarations,
     * disciplinary steps they may handle (by number, without a name),
     * medical visits, equipment kept after leaving. The French text is a key
     * with its values, so the overview can translate it.
     *
     * @return list<array{group: string, key: string, params: array<string, string>, due_on: string|null, overdue: bool, url: string}>
     */
    public function administration(User $viewer): array
    {
        if (! $viewer->isHr()) {
            return [];
        }

        $accidents = WorkAccident::with('user:id,name')
            ->where('user_id', '!=', $viewer->id)
            ->where(fn (Builder $q) => $q->whereNull('insurer_declared_on')->orWhereNull('labour_declared_on')
                ->orWhere(fn (Builder $q) => $q->whereNotNull('certificate_received_on')->whereNull('certificate_sent_on')))
            ->get()
            ->flatMap(fn (WorkAccident $accident) => array_map(fn (array $step) => [
                'group' => 'Accidents du travail',
                'key' => match ($step['key']) {
                    'insurer' => ":name : déclarer l'accident du :date à l'assureur",
                    'certificate' => ":name : transmettre à l'assureur le certificat médical de l'accident du :date",
                    default => ":name : informer la direction régionale de l'emploi de l'accident du :date",
                },
                'params' => ['name' => (string) $accident->user?->name, 'date' => $accident->occurred_at->format('d/m/Y')],
                'due_on' => $step['due_on'],
                'overdue' => $step['overdue'],
                'url' => '/admin/sante-travail',
            ], $accident->pendingSteps()));

        $cases = DisciplinaryCase::visibleTo($viewer)->underWay()->with('user:id,role')->get()
            ->filter(fn (DisciplinaryCase $case) => $case->nextDeadline() !== null)
            ->map(fn (DisciplinaryCase $case) => [
                'group' => 'Procédures disciplinaires',
                'key' => $case->decided_on ? 'Dossier :number : remettre la décision à l\'employé' : 'Dossier :number : entendre l\'employé',
                'params' => ['number' => $case->number],
                'due_on' => $case->nextDeadline()['due_on'],
                'overdue' => $case->nextDeadline()['overdue'],
                'url' => "/admin/disciplinaire/{$case->id}",
            ]);

        $visits = collect($this->health->due())->where('user_id', '!=', $viewer->id)
            // Booked in time: nothing left to do before the appointment.
            ->reject(fn (array $visit) => $visit['planned_on'] !== null && $visit['planned_on'] >= today()->toDateString())
            ->map(fn (array $visit) => [
                'group' => 'Visites médicales',
                'key' => match ($visit['kind']) {
                    'embauche' => ":name : visite d'embauche",
                    'reprise' => ':name : visite de reprise',
                    default => ':name : visite périodique',
                },
                'params' => ['name' => $visit['name']],
                'due_on' => $visit['due_on'],
                'overdue' => $visit['overdue'],
                'url' => '/admin/sante-travail',
            ]);

        $equipment = EquipmentAssignment::with(['item', 'handover.user:id,name'])->whereNull('returned_on')
            ->whereHas('handover.user', fn (Builder $user) => $user->whereNotNull('deactivated_at')
                ->orWhereHas('departures', fn (Builder $departure) => $departure->whereDate('last_day', '<=', today())))
            ->get()
            ->map(fn (EquipmentAssignment $held) => [
                'group' => 'Matériel non rendu',
                'key' => ':name (parti) : :item',
                'params' => ['name' => (string) $held->handover->user?->name, 'item' => $held->item->label()],
                'due_on' => null,
                'overdue' => true,
                'url' => '/admin/materiel',
            ]);

        // Undated ones (equipment) last.
        return collect([...$accidents, ...$cases, ...$visits, ...$equipment])->sortBy(fn (array $item) => $item['due_on'] ?? '9999')->values()->all();
    }

    /**
     * Working days since the request reached its current step: submission, or the
     * manager's approval.
     */
    public function waitingDays(Demande $demande): int
    {
        $since = $demande->etat === LeaveStatus::ManagerApproved ? $demande->updated_at : $demande->created_at;

        if (! $since || $since->isToday()) {
            return 0;
        }

        return $this->calculator->workingDays($since->copy()->addDay()->startOfDay(), today());
    }
}
