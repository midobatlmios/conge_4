<?php

namespace App\Http\Controllers;

use App\Enums\AttestationType;
use App\Enums\CareerChangeKind;
use App\Enums\ChecklistKind;
use App\Enums\DepartureReason;
use App\Enums\DocumentCategory;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Requests\Admin\UpdateEmployeeProfileRequest;
use App\Models\Checklist;
use App\Models\Demande;
use App\Models\Department;
use App\Models\DisciplinaryCase;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EquipmentAssignment;
use App\Models\MedicalVisit;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Models\WorkAccident;
use App\Models\WorkTeam;
use App\Services\FinalSettlement;
use App\Services\LeaveCalculator;
use App\Services\OccupationalHealth;
use App\Services\WorkPlanning;
use App\Support\SecurityPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An employee's file: record and personal data. Admin and RH edit it, Paie reads
 * it (route middleware); the employee can only read their own personal data (own()).
 * Managers and colleagues never see it.
 */
class EmployeeController extends Controller
{
    /** @return array{id: int, name: string, cycle: string|null}|null Their work team today (7.10) */
    private function workTeam(User $user): ?array
    {
        $planning = app(WorkPlanning::class);
        $team = WorkTeam::find($planning->teamOn($user->id, today()->toDateString()));
        $current = $team === null ? null : ($planning->timeline($team->id, today()->toDateString())[0] ?? null);

        return $team === null ? null : [
            'id' => $team->id,
            'name' => $team->name,
            'cycle' => $current !== null && $current['from'] === today()->toDateString() ? $current['cycle'] : null,
        ];
    }

    public function show(Request $request, User $user): Response
    {
        PersonalDataAccess::record($request->user(), $user, 'view_file');

        $user->load(['department:id,name', 'site:id,name', 'manager:id,name', 'profile.editor:id,name']);
        $profile = $user->profile;
        $user->unsetRelation('profile');

        return Inertia::render('Admin/Employee', [
            'employee' => $user,
            'profile' => $profile,
            'missing' => $profile?->missingEssentials() ?? array_values(EmployeeProfile::ESSENTIAL),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'managers' => User::active()->orderBy('name')->get(['id', 'name']),
            'roles' => AdminController::roleOptions($request->user()),
            'passwordRules' => SecurityPolicy::for()->passwordHint(),
            'documents' => EmployeeDocumentController::folder($user, withVersions: true),
            'contracts' => $user->contracts->map(EmploymentContractController::present(...))->all(),
            'contractAlerts' => EmploymentContractController::alerts(collect([$user])),
            'contractOptions' => EmploymentContractController::options(),
            'careerChanges' => $user->careerChanges()->with('author:id,name')->get()->map->present(),
            'careerKinds' => CareerChangeKind::options(),
            // "Appliquer" on a review recommendation: the career-change form opens pre-filled.
            'recommendation' => $this->recommendation($request, $user),
            'sickDays' => $this->sickDays($user),
            // Delegation of their approvals, when they manage a team.
            'isManager' => $user->isManager(),
            'delegations' => $user->delegationsGiven()->notOver()->with('delegate:id,name')->get()->map->present(),
            'nextLeave' => $this->nextLeave($user),
            'workTeam' => $this->workTeam($user),
            'attestations' => $user->attestations()->with(['handler:id,name', 'revoker:id,name'])->latest()->get()->map->present(),
            'attestationTypes' => AttestationType::options(),
            'documentCategories' => DocumentCategory::options(),
            'documentTags' => EmployeeDocument::knownTags(),
            'documentMaxKb' => config('conge.employee_document_max_kb'),
            // Arrival / departure (7.1): checklists, the departure and its settlement.
            'checklists' => ChecklistController::load($user->checklists())->get()->map(fn (Checklist $checklist) => $checklist->present($request->user())),
            'checklistKinds' => ChecklistKind::options(),
            'departure' => $user->departures()->with('locker:id,name')->first()?->present(),
            'departureReasons' => DepartureReason::options(),
            'departureHints' => $this->departureHints($user),
            // Training sessions and skills (7.2).
            'trainings' => TrainingController::history($user),
            'skills' => TrainingController::skillsOf($user),
            // Retirement and health plans (7.8), loans and advances (7.9).
            'benefits' => $user->benefitMemberships()->with('plan')->get()->map->summary(),
            'loans' => $user->loans()->with('payments.payslip.run')->get()->map->present(),
            ...$this->administration($request->user(), $user),
        ]);
    }

    /**
     * Equipment (every HR reader), then what only Admin and RH see, never about
     * themselves: disciplinary cases (7.5) and occupational health (7.7).
     *
     * @return array<string, mixed>
     */
    private function administration(User $viewer, User $user): array
    {
        $isHr = $viewer->isHr() && ! $viewer->is($user);

        return [
            'equipment' => $user->equipmentHandovers()->with(['assignments.item', 'files'])->get()->map->present(),
            'disciplinaryCases' => $isHr && $viewer->canManageAccount($user)
                ? DisciplinaryCase::visibleTo($viewer)->where('user_id', $user->id)->latest('id')->get()
                    ->each->setRelation('user', $user)->map->summary()
                : null,
            'health' => $isHr ? [
                'next' => app(OccupationalHealth::class)->forEmployee($user),
                'visits' => $user->medicalVisits()->with('files')->limit(5)->get()->map(fn (MedicalVisit $visit) => Arr::except($visit->present(), 'restrictions')),
                'accidents' => $user->workAccidents()->get()->map(fn (WorkAccident $accident) => [
                    'id' => $accident->id,
                    'kind_label' => $accident->kind->label(),
                    'occurred_on' => $accident->occurred_at->toDateString(),
                    'pending' => count($accident->pendingSteps()),
                ]),
            ] : null,
        ];
    }

    /**
     * Sick leave this year (declared or validated): working days off and the
     * calendar days the CNSS counts.
     *
     * @return array{year: int, working: float, calendar: int, count: int}
     */
    private function sickDays(User $user): array
    {
        $from = now()->startOfYear();
        $to = now()->endOfYear()->startOfDay();
        $leaves = $user->demandes()
            ->where('type_conge', LeaveType::Sick)
            ->whereNotIn('etat', LeaveStatus::inactive())
            ->whereDate('date_debut', '<=', $to)
            ->whereDate('date_fin', '>=', $from)
            ->get();
        $calculator = app(LeaveCalculator::class)->forUser($user);

        return [
            'year' => $from->year,
            'working' => $leaves->sum(fn (Demande $leave) => $calculator->leaveDays($leave->date_debut, $leave->date_fin, false, false, $from, $to)),
            'calendar' => $leaves->sum(fn (Demande $leave) => (int) Carbon::parse($leave->date_debut)->max($from)->diffInDays(Carbon::parse($leave->date_fin)->min($to)) + 1),
            'count' => $leaves->count(),
        ];
    }

    /** @return array<string, mixed>|null A pending review recommendation to apply (?recommendation=review id). */
    private function recommendation(Request $request, User $user): ?array
    {
        $review = $request->integer('recommendation')
            ? \App\Models\Review::with('campaign')->where('user_id', $user->id)->where('recommendation_status', 'pending')->find($request->integer('recommendation'))
            : null;

        return $review ? [
            'review_id' => $review->id,
            'kind' => $review->recommendation === 'raise' ? 'augmentation' : 'promotion',
            'job_title' => $review->recommended_job_title,
            'gross_salary' => $review->recommended_salary === null ? null : (float) $review->recommended_salary,
            'notes' => "Entretien annuel {$review->campaign->year} : {$review->recommendation_reason}",
        ] : null;
    }

    /**
     * What the departure form suggests: notice from the category and the seniority today.
     *
     * @return array{notice_days: int, seniority: string, category: string|null}
     */
    private function departureHints(User $user): array
    {
        $settlement = app(FinalSettlement::class);

        return [
            'notice_days' => $settlement->suggestedNoticeDays($user),
            'seniority' => FinalSettlement::seniorityText($settlement->seniorityMonths($user, today())),
            'category' => $user->currentContract()?->category?->label(),
        ];
    }

    /** @return array{start: string, end: string}|null The employee's next booked leave. */
    private function nextLeave(User $user): ?array
    {
        $leave = $user->demandes()->whereIn('etat', LeaveStatus::booked())->whereDate('date_fin', '>=', today())->orderBy('date_debut')->first();

        return $leave ? ['start' => Carbon::parse($leave->date_debut)->toDateString(), 'end' => Carbon::parse($leave->date_fin)->toDateString()] : null;
    }

    public function updateProfile(UpdateEmployeeProfileRequest $request, User $user): RedirectResponse
    {
        $profile = $user->profile ?? new EmployeeProfile;
        $profile->user_id = $user->id;
        $profile->fill($request->validated());

        if ($profile->isDirty()) {
            // Which fields changed, never their values.
            PersonalDataAccess::record($request->user(), $user, 'update_profile', implode(', ', array_map(
                fn (string $field) => $request->attributes()[$field] ?? $field,
                array_keys($profile->getDirty()),
            )));
            $profile->updated_by = $request->user()->id;
            $profile->save();
        }

        return back()->with('success', 'Données personnelles enregistrées.');
    }

    /** The signed-in employee's own personal data, read-only (Paramètres). */
    public function own(Request $request): Response
    {
        return Inertia::render('settings/personal-data', [
            'profile' => $request->user()->profile?->makeHidden(['updated_by', 'user_id']),
            'contracts' => $request->user()->contracts->map(EmploymentContractController::present(...))->all(),
            'careerChanges' => $request->user()->careerChanges()->get()->map->present(),
            // Company equipment they have (7.6).
            'equipment' => EquipmentAssignment::heldBy($request->user())->with('handover')->get()->map(fn (EquipmentAssignment $held) => [
                'id' => $held->id, 'label' => $held->item->label(), 'since' => $held->handover->handed_on->toDateString(),
            ]),
        ]);
    }
}
