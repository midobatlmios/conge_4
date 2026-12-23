<?php

namespace App\Services\Analytics;

use App\Enums\LeaveStatus;
use App\Models\Demande;
use App\Models\User;
use App\Services\LeaveCalculator;
use App\Services\WorkPlanning;
use App\Support\LeaveRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Team coverage (roadmap 10.3): per department and working day, the share of
 * its people away.
 *
 * Definitions:
 * - Members of a department on a day: active employees in it, hired on or
 *   before that day; with a planning of their own (7.10), only when they are
 *   to work that day. Employees without a department form their own group.
 * - Away: covered by leave of any type; a half day counts 0.5.
 * - Heatmap: accepted and pending leave (what is planned and asked for).
 *   Departments under 5 people are merged into « Autres ».
 * - Warning before approving a request: accepted leave plus that request, on
 *   each of its working days; shown when the share goes above the company's
 *   threshold (leave rule coverage_threshold, 30 % by default).
 */
class TeamCoverage
{
    /** Smaller departments are not shown on their own. */
    public const MIN_GROUP = 5;

    public const MONTHS = 3;

    public function __construct(private readonly LeaveCalculator $calculator, private readonly WorkPlanning $planning) {}

    public function threshold(): int
    {
        return (int) LeaveRules::get('coverage_threshold');
    }

    /**
     * Share away per group and working day, from today for 3 months.
     *
     * @return array<string, mixed>
     */
    public function heatmap(): array
    {
        $from = today();
        $to = $from->copy()->addMonthsNoOverflow(self::MONTHS)->subDay();
        $people = User::active()->with('department:id,name')->get();
        $leaves = $this->leaves($people, $from, $to, [...LeaveStatus::booked(), ...LeaveStatus::awaiting()]);
        [$days, $usual] = $this->workingDays($people, $from, $to);

        // Departments under MIN_GROUP people go into one « Autres » group.
        $groups = $people->groupBy(fn (User $user) => $user->department_id ?? 0)
            ->map(fn (Collection $members) => [
                'name' => $members->first()->department?->name,
                'members' => $members,
            ]);
        $small = $groups->filter(fn (array $group) => $group['members']->count() < self::MIN_GROUP);
        $groups = $groups->diffKeys($small)
            ->sortBy(fn (array $group) => [$group['name'] === null, $group['name']])
            ->map(fn (array $group) => ['name' => $group['name'] ?? 'Sans département', 'other' => false, 'members' => $group['members']]);
        if ($small->isNotEmpty()) {
            $groups->put('other', ['name' => 'Autres', 'other' => true, 'members' => $small->flatMap(fn (array $group) => $group['members'])]);
        }

        $threshold = $this->threshold();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'threshold' => $threshold,
            'days' => array_map(fn (Carbon $day) => $day->toDateString(), $days),
            'groups' => $groups->map(function (array $group) use ($days, $usual, $leaves, $threshold) {
                $cells = [];
                foreach ($days as $i => $day) {
                    $members = $group['members']->filter(fn (User $user) => $this->worksOn($user, $day, $usual[$i]));
                    $accepted = 0.0;
                    $pending = 0.0;
                    foreach ($members as $member) {
                        foreach ($leaves[$member->id] ?? [] as $leave) {
                            $weight = $this->weight($leave, $day);
                            if ($weight > 0) {
                                in_array($leave->etat, LeaveStatus::booked(), true) ? $accepted += $weight : $pending += $weight;
                                break; // One leave per person and day (requests cannot overlap).
                            }
                        }
                    }
                    $total = $members->count();
                    $cells[] = [
                        'total' => $total,
                        'accepted' => $accepted,
                        'pending' => $pending,
                        'share' => $total > 0 ? round(($accepted + $pending) / $total * 100, 1) : null,
                    ];
                }
                $shares = array_filter(array_column($cells, 'share'), fn ($share) => $share !== null);

                return [
                    'name' => $group['name'],
                    'other' => $group['other'],
                    'size' => $group['members']->count(),
                    'cells' => $cells,
                    'peak' => $shares === [] ? null : max($shares),
                    'days_over' => count(array_filter($shares, fn (float $share) => $share > $threshold)),
                ];
            })->values()->all(),
        ];
    }

    /**
     * The warning for each request still waiting for a decision, by request id
     * (null when approving it keeps every day at or under the threshold): its
     * worst day, with accepted leave and the request itself counted.
     *
     * @param  Collection<int, Demande>  $requests
     * @return array<int, array{date: string, away: float, total: int, share: float, threshold: int, department: ?string}|null>
     */
    public function warnings(Collection $requests): array
    {
        $requests = $requests->filter(fn (Demande $demande) => in_array($demande->etat, LeaveStatus::awaiting(), true)
            && Carbon::parse($demande->date_fin)->gte(today()));
        if ($requests->isEmpty()) {
            return [];
        }

        // Loaded here: callers may have loaded the requesters with a few columns only.
        $owners = User::with('department:id,name')->whereKey($requests->pluck('user_id')->unique()->all())->get()->keyBy('id');
        $from = Carbon::parse($requests->min('date_debut'))->startOfDay()->max(today())->copy();
        $to = Carbon::parse($requests->max('date_fin'))->startOfDay();
        $departments = $owners->pluck('department_id')->unique();
        $people = User::active()
            ->where(fn ($query) => $query->whereIn('department_id', $departments->filter()->all())
                ->when($departments->contains(null), fn ($query) => $query->orWhereNull('department_id')))
            ->get();
        $leaves = $this->leaves($people, $from, $to, LeaveStatus::booked());
        $threshold = $this->threshold();
        $result = [];

        foreach ($requests as $demande) {
            $owner = $owners[$demande->user_id] ?? null;
            $members = $people->filter(fn (User $user) => $user->department_id === $owner?->department_id);
            $calendar = $this->calculator->forUser($owner);
            $worst = null;
            $start = Carbon::parse($demande->date_debut)->startOfDay()->max(today())->copy();

            for ($day = $start; $day->lte(Carbon::parse($demande->date_fin)); $day->addDay()) {
                if (! $calendar->isWorkingDay($day)) {
                    continue;
                }
                $present = $members->filter(fn (User $user) => $this->worksOn($user, $day, true));
                // The requester counts even before their hire date or when deactivated.
                $total = $present->count() + ($present->contains('id', $owner?->id) ? 0 : 1);
                $away = $this->weight($demande, $day);
                foreach ($present as $member) {
                    if ($member->id === $owner?->id) {
                        continue;
                    }
                    foreach ($leaves[$member->id] ?? [] as $leave) {
                        if (($weight = $this->weight($leave, $day)) > 0) {
                            $away += $weight;
                            break;
                        }
                    }
                }
                $share = round($away / $total * 100, 1);
                if ($worst === null || $share > $worst['share']) {
                    $worst = ['date' => $day->toDateString(), 'away' => $away, 'total' => $total, 'share' => $share];
                }
            }

            $result[$demande->id] = $worst !== null && $worst['share'] > $threshold
                ? [...$worst, 'threshold' => $threshold, 'department' => $owner?->department?->name]
                : null;
        }

        return $result;
    }

    /** @return array<int, Collection<int, Demande>> Leave by user id. */
    private function leaves(Collection $people, Carbon $from, Carbon $to, array $statuses): array
    {
        return Demande::query()
            ->whereIn('user_id', $people->pluck('id')->all())
            ->whereIn('etat', $statuses)
            ->whereDate('date_debut', '<=', $to)
            ->whereDate('date_fin', '>=', $from)
            ->get()
            ->groupBy('user_id')
            ->all();
    }

    /** How much of $day a leave covers: 0, 0.5 or 1 (rest days are skipped by the callers). */
    private function weight(Demande $leave, Carbon $day): float
    {
        $start = Carbon::parse($leave->date_debut)->startOfDay();
        $end = Carbon::parse($leave->date_fin)->startOfDay();
        if ($day->lt($start) || $day->gt($end)) {
            return 0.0;
        }

        return 1.0
            - (($leave->start_half && $day->isSameDay($start)) ? 0.5 : 0.0)
            - (($leave->end_half && $day->isSameDay($end)) ? 0.5 : 0.0);
    }

    /**
     * Working days of the company calendar, and the other days a team works on.
     *
     * @return array{0: list<Carbon>, 1: list<bool>} The days, and whether each is in the company calendar
     */
    private function workingDays(Collection $people, Carbon $from, Carbon $to): array
    {
        $calendar = $this->calculator->forSite(null);
        $planned = $people->filter(fn (User $user) => $this->planning->hasOwnDays($user->id));
        $days = $usual = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $works = $calendar->isWorkingDay($day);
            if ($works || $planned->contains(fn (User $user) => $this->worksOn($user, $day, false))) {
                $days[] = $day->copy();
                $usual[] = $works;
            }
        }

        return [$days, $usual];
    }

    /**
     * Whether someone is to work that day.
     *
     * @param  bool  $usual  what holds for those without a planning of their own
     */
    private function worksOn(User $user, Carbon $day, bool $usual): bool
    {
        return $this->employedOn($user, $day)
            && ($this->planning->hasOwnDays($user->id) ? $this->calculator->forUser($user)->isWorkingDay($day) : $usual);
    }

    private function employedOn(User $user, Carbon $day): bool
    {
        return ! $user->hire_date || $user->hire_date->lte($day);
    }
}
