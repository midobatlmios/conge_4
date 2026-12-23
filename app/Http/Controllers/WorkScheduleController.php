<?php

namespace App\Http\Controllers;

use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkPeriod;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Services\PlanningNotices;
use App\Services\WorkingTimeChecks;
use App\Services\WorkPlanning;
use App\Support\CycleModels;
use App\Support\LeaveRules;
use App\Support\ShiftTimes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Horaires et équipes » (roadmap 7.10): the shifts, the cycles that repeat
 * them, and the teams that follow a cycle (their routes: WorkTeamController).
 * Admin and RH change them, Paie reads.
 */
class WorkScheduleController extends Controller
{
    /** Longest shift: beyond, a clocked arrival is taken as one without a departure. */
    private const LONGEST = 16 * 60;

    public function index(WorkPlanning $planning): Response
    {
        $today = today()->toDateString();
        $cycles = WorkCycle::orderBy('name')->get();
        $followed = WorkPeriod::query()->notOver()->whereNotNull('work_cycle_id')->pluck('work_cycle_id')->unique();
        $members = WorkTeamMember::with('user:id,name,job_title,deactivated_at')->notOver()->orderBy('starts_on')->get()
            ->reject(fn (WorkTeamMember $member) => $member->user->deactivated_at !== null);

        return Inertia::render('Admin/WorkSchedules', [
            'shifts' => WorkShift::orderBy('starts_at')->orderBy('name')->get()->map(fn (WorkShift $shift) => $shift->present() + [
                'cycles' => $cycles->filter(fn (WorkCycle $cycle) => in_array($shift->id, $cycle->days, true))->pluck('name')->values(),
                'dated' => $this->isPlanned($shift),
            ]),
            'cycles' => $cycles->map(fn (WorkCycle $cycle) => [
                ...$cycle->only(['id', 'name', 'weekly', 'days', 'works_holidays']),
                'week_minutes' => WorkingTimeChecks::weekly($cycle->shifts()),
                'notes' => WorkingTimeChecks::of($cycle),
                'followed' => $followed->contains($cycle->id),
            ]),
            'teams' => WorkTeam::orderBy('name')->get()->map(fn (WorkTeam $team) => [
                ...$team->only(['id', 'name']),
                'members' => $members->where('work_team_id', $team->id)
                    ->sortBy(fn (WorkTeamMember $member) => mb_strtolower($member->user->name))
                    ->map(fn (WorkTeamMember $member) => [
                        'id' => $member->id,
                        'user_id' => $member->user_id,
                        'name' => $member->user->name,
                        'job_title' => $member->user->job_title,
                        'starts_on' => $member->starts_on->toDateString(),
                        'ends_on' => $member->ends_on?->toDateString(),
                    ])->values(),
                'timeline' => $planning->timeline($team->id, $today),
            ]),
            'everyone' => [
                'timeline' => $planning->timeline(null, $today),
                'people' => User::active()->whereNotIn('id', $members->where('starts_on', '<=', today())->pluck('user_id'))->count(),
            ],
            'usual' => $planning->usual()->present() + ['days' => LeaveRules::get('working_days')],
            'people' => User::active()->orderBy('name')->get(['id', 'name', 'job_title'])->map(fn (User $person) => [
                ...$person->only(['id', 'name', 'job_title']),
                'team_id' => $planning->teamOn($person->id, $today),
            ]),
            'colors' => WorkShift::COLORS,
            'models' => collect(CycleModels::ALL)->map(fn (array $model, string $key) => ['key' => $key, 'name' => $model['name'], 'exists' => $cycles->contains('name', $model['name'])])->values(),
        ]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        WorkShift::create($this->validateShift($request));

        return back()->with('success', 'Horaire ajouté.');
    }

    /** New hours apply from a day on; the days before keep theirs. */
    public function updateShift(Request $request, WorkShift $shift, PlanningNotices $notices): RedirectResponse
    {
        $validated = $this->validateShift($request, $shift);
        $planned = $this->isPlanned($shift);
        $from = $this->appliesFrom($request, $planned);
        $hoursBefore = $shift->times()->hours();
        $shift->fill($validated);
        foreach (WorkCycle::all()->filter(fn (WorkCycle $cycle) => in_array($shift->id, $cycle->days, true)) as $cycle) {
            $this->refuseOverlap($cycle->days, 'ends_at', $shift);
        }

        DB::transaction(function () use ($shift, $from) {
            $shift->save();
            $shift->applyFrom($from);
        });
        if ($shift->times()->hours() !== $hoursBefore) {
            $notices->periods(WorkPeriod::query()->notOver($from)->get()->filter(fn (WorkPeriod $period) => $this->uses($period, $shift)), $from, $request->user());
        }

        return back()->with('success', 'Horaire enregistré.');
    }

    public function destroyShift(WorkShift $shift): RedirectResponse
    {
        $cycles = WorkCycle::all()->filter(fn (WorkCycle $cycle) => in_array($shift->id, $cycle->days, true))->pluck('name');
        if ($cycles->isNotEmpty()) {
            throw ValidationException::withMessages(['shift' => __('Cet horaire sert dans : :names. Retirez-le d\'abord de ces cycles.', ['names' => $cycles->implode(', ')])]);
        }
        $shift->delete();

        return back()->with('success', 'Horaire supprimé.');
    }

    public function storeCycle(Request $request): RedirectResponse
    {
        WorkCycle::create($this->validateCycle($request));

        return back()->with('success', 'Cycle ajouté : vous pouvez le donner à une équipe.');
    }

    /** New days apply from a day on, in the teams that follow it; the days before keep theirs. */
    public function updateCycle(Request $request, WorkCycle $cycle, PlanningNotices $notices): RedirectResponse
    {
        $validated = $this->validateCycle($request, $cycle);
        $periods = $cycle->periods()->notOver()->get();
        if ($periods->isNotEmpty() && (count($validated['days']) !== count($cycle->days) || $validated['weekly'] !== $cycle->weekly)) {
            // A team's place in the cycle would no longer mean anything.
            throw ValidationException::withMessages(['days' => __('Une équipe suit ce cycle : son nombre de jours ne change plus. Créez un autre cycle, puis donnez-le à l\'équipe.')]);
        }
        $from = $this->appliesFrom($request, $periods->isNotEmpty());
        $changed = $validated['days'] !== $cycle->days || $validated['works_holidays'] !== $cycle->works_holidays;

        DB::transaction(function () use ($cycle, $validated, $from) {
            $cycle->update($validated);
            $cycle->applyFrom($from);
        });
        if ($changed) {
            $notices->periods($periods, $from, $request->user());
        }

        return back()->with('success', 'Cycle enregistré.');
    }

    /** What was worked with it stays: the periods keep their copy. */
    public function destroyCycle(WorkCycle $cycle): RedirectResponse
    {
        if ($cycle->periods()->notOver()->exists()) {
            throw ValidationException::withMessages(['cycle' => __('Une équipe suit ce cycle : donnez-lui-en d\'abord un autre.')]);
        }
        $cycle->delete();

        return back()->with('success', 'Cycle supprimé.');
    }

    /** A ready-made rotation: its shifts, its cycle and empty teams. */
    public function storeModel(Request $request): RedirectResponse
    {
        $validated = $request->validate(['model' => ['required', Rule::in(array_keys(CycleModels::ALL))]]);
        $name = CycleModels::ALL[$validated['model']]['name'];
        if (WorkCycle::where('name', $name)->exists()) {
            throw ValidationException::withMessages(['model' => __('Un cycle « :name » existe déjà.', ['name' => $name])]);
        }
        CycleModels::create($validated['model'], today()->startOfWeek(Carbon::MONDAY)->toDateString());

        return back()->with('success', 'Rotation créée : adaptez ses horaires, puis ajoutez les employés à chaque équipe.');
    }

    /** The day a change starts; needed as soon as someone's days depend on it. */
    private function appliesFrom(Request $request, bool $planned): string
    {
        $validated = $request->validate(
            ['applies_from' => [$planned ? 'required' : 'nullable', 'date_format:Y-m-d']],
            [], ['applies_from' => 'date d\'effet'],
        );

        return $validated['applies_from'] ?? today()->toDateString();
    }

    /** Followed now or later in a cycle, or given to someone for a day to come. */
    private function isPlanned(WorkShift $shift): bool
    {
        return WorkPeriod::query()->notOver()->get()->contains(fn (WorkPeriod $period) => $this->uses($period, $shift))
            || ShiftChange::where('work_shift_id', $shift->id)->whereDate('date', '>=', today())->exists();
    }

    private function uses(WorkPeriod $period, WorkShift $shift): bool
    {
        return in_array($shift->id, collect($period->versions)->last()['days'], true);
    }

    /** @return array<string, mixed> */
    private function validateShift(Request $request, ?WorkShift $shift = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:40', WorkShift::uniqueInCompany('name')->ignore($shift)],
            'color' => ['required', Rule::in(WorkShift::COLORS)],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'break_start' => ['nullable', 'required_with:break_end', 'date_format:H:i'],
            'break_end' => ['nullable', 'required_with:break_start', 'date_format:H:i', 'different:break_start'],
        ], ['ends_at.different' => __('La fin doit être différente du début.')], [
            'name' => 'nom', 'color' => 'couleur', 'starts_at' => 'début', 'ends_at' => 'fin', 'break_start' => 'début de pause', 'break_end' => 'fin de pause',
        ]);
        $validated += ['break_start' => null, 'break_end' => null];

        $times = ShiftTimes::from($validated);
        if ($times->breakStart < $times->start || $times->breakEnd > $times->end) {
            throw ValidationException::withMessages(['break_start' => __('La pause doit être pendant l\'horaire.')]);
        }
        if ($times->end - $times->start > self::LONGEST) {
            throw ValidationException::withMessages(['ends_at' => __('Un horaire ne dépasse pas 16 heures.')]);
        }

        return $validated;
    }

    /** @return array<string, mixed> */
    private function validateCycle(Request $request, ?WorkCycle $cycle = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', WorkCycle::uniqueInCompany('name')->ignore($cycle)],
            'weekly' => ['required', 'boolean'],
            'works_holidays' => ['required', 'boolean'],
            'days' => ['required', 'array', 'min:2', 'max:'.WorkCycle::MAX_DAYS],
            'days.*' => ['nullable', 'integer'],
        ], [], ['name' => 'nom', 'days' => 'jours', 'days.*' => 'horaire']);

        $days = array_map(fn ($id) => $id === null ? null : (int) $id, array_values($validated['days']));
        $weekly = (bool) $validated['weekly'];
        $ids = array_unique(array_filter($days));
        if ($ids === []) {
            throw ValidationException::withMessages(['days' => __('Choisissez au moins un horaire dans le cycle.')]);
        }
        // One query for the whole cycle, in the company only.
        if (WorkShift::whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['days' => __('Un des horaires choisis n\'existe plus.')]);
        }
        if ($weekly && count($days) % 7 !== 0) {
            throw ValidationException::withMessages(['days' => __('Un cycle à la semaine compte des semaines entières.')]);
        }
        $this->refuseOverlap($days, 'days');

        return ['name' => $validated['name'], 'weekly' => $weekly, 'works_holidays' => (bool) $validated['works_holidays'], 'days' => $days];
    }

    /**
     * Two shifts in a row where the second starts before the first ends.
     *
     * @param  list<int|null>  $days
     * @param  WorkShift|null  $changed  a shift with hours not saved yet
     */
    private function refuseOverlap(array $days, string $field, ?WorkShift $changed = null): void
    {
        $shifts = WorkShift::findMany(array_unique(array_filter($days)))->keyBy('id');
        if ($changed !== null) {
            $shifts[$changed->id] = $changed;
        }
        $overlap = WorkingTimeChecks::overlap(array_map(fn (?int $id) => $id === null ? null : $shifts[$id]->times(), $days));
        if ($overlap !== null) {
            throw ValidationException::withMessages([$field => __('« :next » commence avant la fin de « :shift » de la veille.', ['next' => $overlap[1]->name, 'shift' => $overlap[0]->name])]);
        }
    }
}
