<?php

namespace App\Services;

use App\Models\Demande;
use App\Models\Departure;
use App\Models\Holiday;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Support\PlannedDay;
use App\Support\ShiftTimes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who works when over a week (roadmap 7.10), for the Planning page and the
 * sheet to post at the workplace, where each employee's weekly rest must be
 * shown (décret 2-04-513, art. 1). It says that someone is away, never why.
 */
class PlanningBoard
{
    public function __construct(private readonly WorkPlanning $planning) {}

    /**
     * The people whose planning someone may see that week: everyone for HR and
     * Paie; for the others their team, their department and those they manage.
     */
    public function visibleTo(User $viewer, Carbon $monday): Collection
    {
        $sunday = $monday->copy()->addDays(6);
        $inWeek = fn (Builder $query) => $this->inTeamBetween($query, $monday, $sunday);
        $seesAll = $viewer->canViewHr();
        $teams = $seesAll ? [] : $viewer->workTeams()->where($inWeek)->pluck('work_team_id');

        return User::active()
            ->where(fn (Builder $query) => $query->whereNull('hire_date')->orWhereDate('hire_date', '<=', $sunday))
            ->when(! $seesAll, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereKey($viewer->id)
                ->when($viewer->department_id, fn (Builder $query) => $query->orWhere('department_id', $viewer->department_id))
                ->orWhereIn('manager_id', [$viewer->id, ...$viewer->delegatingManagerIds()])
                ->orWhereHas('workTeams', fn (Builder $query) => $query->whereIn('work_team_id', $teams)->where($inWeek))))
            ->orderBy('name')
            ->get(['id', 'name', 'job_title', 'department_id', 'site_id', 'manager_id', 'hire_date', 'role']);
    }

    /** @return list<array{date: string, holiday: string|null}> The days of a week, with the national holidays. */
    public function days(Carbon $monday): array
    {
        $holidays = Holiday::whereNull('site_id')->get()->keyBy(fn (Holiday $holiday) => $holiday->key());

        return array_map(function (int $offset) use ($monday, $holidays) {
            $day = $monday->copy()->addDays($offset);

            return ['date' => $day->toDateString(), 'holiday' => ($holidays[$day->toDateString()] ?? $holidays[$day->format('m-d')] ?? null)?->name];
        }, range(0, 6));
    }

    /**
     * The week by team, those without a team last.
     *
     * @param  Collection<int, User>  $people
     * @return list<array<string, mixed>>
     */
    public function week(Collection $people, Carbon $monday, User $viewer): array
    {
        $rows = $this->rows($people, $monday, $monday->copy()->addDays(6), $viewer);
        $teams = WorkTeam::orderBy('name')->pluck('name', 'id');

        return $people->groupBy(fn (User $person) => $this->teamInWeek($person, $monday) ?? 0)
            ->map(fn (Collection $members, int $teamId) => [
                'id' => $teamId ?: null,
                'name' => $teams[$teamId] ?? null,
                'people' => $members->map(fn (User $person) => $rows[$person->id])->values()->all(),
                'counts' => $this->counts($members->map(fn (User $person) => $rows[$person->id]['days'])->all()),
            ])
            ->sortBy(fn (array $group) => $group['id'] === null ? [1, ''] : [0, mb_strtolower((string) $group['name'])])
            ->values()->all();
    }

    /** @return list<array<string, mixed>> Someone's own next days, from today. */
    public function next(User $person, int $days = 14): array
    {
        return $this->rows(collect([$person]), today(), today()->addDays($days - 1), $person)[$person->id]['days'];
    }

    /**
     * @param  Collection<int, User>  $people
     * @return array<int, array<string, mixed>> By user id
     */
    private function rows(Collection $people, Carbon $from, Carbon $to, User $viewer): array
    {
        $ids = $people->pluck('id');
        $leaves = Demande::whereIn('user_id', $ids)->awayBetween($from, $to)->get()->groupBy('user_id');
        $changes = ShiftChange::whereIn('user_id', $ids)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->groupBy('user_id');
        $lastDays = Departure::whereIn('user_id', $ids)->orderBy('last_day')->get()->keyBy('user_id')->map(fn (Departure $departure) => $departure->last_day->toDateString());

        $allowed = ShiftChange::allowedFor($viewer);

        return $people->mapWithKeys(function (User $person) use ($from, $to, $viewer, $leaves, $changes, $lastDays, $allowed) {
            $canChange = $allowed($person);
            $changed = ($changes[$person->id] ?? collect())->keyBy(fn (ShiftChange $change) => $change->date->toDateString());
            $days = [];
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                $date = $day->toDateString();
                $days[] = $this->cell($person, $day, $leaves[$person->id] ?? collect(), $changed[$date] ?? null, $lastDays[$person->id] ?? null, $canChange || $person->is($viewer));
            }

            return [$person->id => [
                'id' => $person->id,
                'name' => $person->name,
                'job_title' => $person->job_title,
                'mine' => $person->is($viewer),
                'can_change' => $canChange,
                'days' => $days,
                'minutes' => array_sum(array_column($days, 'minutes')),
                'rest' => collect($days)->contains(fn (array $cell) => $cell['minutes'] === 0),
            ]];
        })->all();
    }

    /**
     * @param  Collection<int, Demande>  $leaves
     * @return array<string, mixed>
     */
    private function cell(User $person, Carbon $day, Collection $leaves, ?ShiftChange $change, ?string $lastDay, bool $withDetails): array
    {
        $date = $day->toDateString();
        $employed = ($person->hire_date === null || $person->hire_date->toDateString() <= $date) && ($lastDay === null || $date <= $lastDay);
        $planned = $employed ? $this->planning->dayOf($person, $day) : new PlannedDay(null);
        $away = $planned->shift === null ? null : $leaves->map(fn (Demande $leave) => $leave->partOn($day))->filter();
        // A leave of the morning and another of the afternoon: away all day.
        $away = $away === null || $away->isEmpty() ? null : ($away->count() > 1 ? 'full' : $away->first());

        return [
            'date' => $date,
            'employed' => $employed,
            'shift' => $planned->shift?->present(),
            'usual' => $planned->usual,
            'holiday' => $employed && $this->planning->isHoliday($date, $person->site_id),
            'extra' => $planned->extra,
            'away' => $away,
            'minutes' => $this->minutes($planned->shift, $away),
            'start' => $planned->shift?->start,
            'change' => $change === null || ! $employed ? null : [
                'id' => $change->id,
                'reason' => $withDetails ? $change->reason : null,
                'instead_of' => $this->planning->unchanged($day, $person->id, $person->site_id)->shift?->present(),
            ],
        ];
    }

    private function minutes(?ShiftTimes $shift, ?string $away): int
    {
        return match (true) {
            $shift === null, $away === 'full' => 0,
            $away === 'morning_off' => $shift->between($shift->breakEnd, $shift->end),
            $away === 'afternoon_off' => $shift->between($shift->start, $shift->breakStart),
            default => $shift->length(),
        };
    }

    /** The team someone is in that week: the first one, when they change during it. */
    public function teamInWeek(User $person, Carbon $monday): ?int
    {
        for ($i = 0; $i < 7; $i++) {
            if (($team = $this->planning->teamOn($person->id, $monday->copy()->addDays($i)->toDateString())) !== null) {
                return $team;
            }
        }

        return null;
    }

    /**
     * How many people are at work on each shift, each day.
     *
     * @param  list<list<array<string, mixed>>>  $rows
     * @return list<array<string, mixed>>
     */
    private function counts(array $rows): array
    {
        $counts = [];
        foreach ($rows as $days) {
            foreach ($days as $i => $cell) {
                if ($cell['shift'] === null || $cell['away'] === 'full') {
                    continue;
                }
                $key = "{$cell['shift']['name']} {$cell['shift']['hours']}";
                $counts[$key] ??= [...$cell['shift'], 'start' => $cell['start'], 'days' => array_fill(0, count($days), 0)];
                $counts[$key]['days'][$i]++;
            }
        }

        return collect($counts)->sortBy(['start', 'name'])->values()->all();
    }

    /**
     * Team memberships that cover at least a day of the period.
     *
     * @param  Builder<WorkTeamMember>  $query
     */
    private function inTeamBetween(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->notOver($from)->whereDate('starts_on', '<=', $to);
    }
}
