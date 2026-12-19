<?php

namespace App\Services\Analytics;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Demande;
use App\Models\User;
use App\Services\AttendanceCalculator;
use App\Services\LeaveCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Absence patterns over the last 52 weeks (roadmap 10.2): the Bradford factor
 * of each active employee and how many short absences touch a weekend or a
 * public holiday. A prompt for a conversation, never a sanction.
 *
 * Definitions:
 * - Absence day: a working day (the employee's site calendar) covered by sick
 *   leave that is not refused or cancelled (declared sick leave counts while
 *   HR has not refused it, as on the attendance page), or, once attendance
 *   tracking has started, a day the attendance page marks "absent" (no
 *   clocking, no leave). Half days count 0.5.
 * - Stop (spell): consecutive absence days. Weekends and public holidays in
 *   between do not break a stop, so Friday + Monday is one stop of 2 days.
 *   Only the part inside the window counts; a stop over 31 December is one
 *   stop, since the window rolls.
 * - Bradford factor: stops² × days. Many short stops weigh more than one long one.
 * - Short stop: 2 working days or less. Next to a rest day: the calendar day
 *   just before or just after it is not a working day, or one falls inside it
 *   (Friday + Monday).
 * - By chance: share of the window's working days that touch a rest day,
 *   what a one-day stop at a random date would give.
 */
class AbsencePatterns
{
    public const WEEKS = 52;

    /** A stop this long or shorter (working days) is short. */
    public const SHORT_DAYS = 2;

    public function __construct(
        private readonly LeaveCalculator $calculator,
        private readonly AttendanceCalculator $attendance,
    ) {}

    /** @return array{from: Carbon, to: Carbon} */
    public function window(): array
    {
        $to = today();

        return ['from' => $to->copy()->subWeeks(self::WEEKS)->addDay(), 'to' => $to];
    }

    /**
     * Every active employee with at least one stop, highest score first.
     *
     * @return array<string, mixed>
     */
    public function compute(): array
    {
        ['from' => $from, 'to' => $to] = $this->window();
        $people = User::active()->with('department:id,name')->orderBy('name')->get();
        $spells = $this->spells($people, $from, $to);

        $rows = $people
            ->map(function (User $user) use ($spells) {
                $mine = collect($spells[$user->id] ?? []);
                $stops = $mine->count();
                $days = (float) $mine->sum('days');
                $short = $mine->where('short', true);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'department' => $user->department?->name,
                    'stops' => $stops,
                    'days' => $days,
                    'score' => round($stops * $stops * $days, 1),
                    'short' => $short->count(),
                    'short_next_to_rest' => $short->where('next_to_rest', true)->count(),
                    'last' => $mine->last()['end'] ?? null,
                ];
            })
            ->filter(fn (array $row) => $row['stops'] > 0)
            ->sortBy([['score', 'desc'], ['name', 'asc']])
            ->values();

        $short = $rows->sum('short');
        $nextToRest = $rows->sum('short_next_to_rest');

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'attendance_since' => $this->attendanceFrom($from, $to)?->toDateString(),
            'summary' => [
                'employees' => $people->count(),
                'with_stops' => $rows->count(),
                'stops' => $rows->sum('stops'),
                'days' => (float) $rows->sum('days'),
                'short' => $short,
                'short_next_to_rest' => $nextToRest,
                'short_next_to_rest_rate' => $short > 0 ? round($nextToRest / $short * 100, 1) : null,
                'by_chance_rate' => $this->byChanceRate($from, $to),
            ],
            'rows' => $rows->all(),
        ];
    }

    /**
     * One employee's stops in the window, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function stopsOf(User $user): array
    {
        ['from' => $from, 'to' => $to] = $this->window();

        return $this->spells(collect([$user]), $from, $to)[$user->id] ?? [];
    }

    /**
     * Stops per employee.
     *
     * @param  Collection<int, User>  $people
     * @return array<int, list<array{start: string, end: string, days: float, kinds: list<string>, short: bool, next_to_rest: bool}>>
     */
    private function spells(Collection $people, Carbon $from, Carbon $to): array
    {
        $absences = $this->absenceDays($people, $from, $to);
        $result = [];

        foreach ($people as $user) {
            $mine = $absences[$user->id] ?? [];
            if ($mine === []) {
                continue;
            }

            $calendar = $this->calculator->forUser($user);
            $spells = [];
            $current = null;

            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if (! $calendar->isWorkingDay($day)) {
                    continue; // Rest days neither extend nor break a stop.
                }
                $key = $day->toDateString();

                if (isset($mine[$key])) {
                    $current ??= ['start' => $key, 'end' => $key, 'days' => 0.0, 'working_days' => 0, 'kinds' => []];
                    $current['end'] = $key;
                    $current['days'] += $mine[$key]['weight'];
                    $current['working_days']++;
                    $current['kinds'][$mine[$key]['kind']] = true;
                } elseif ($current !== null) {
                    $spells[] = $current;
                    $current = null;
                }
            }
            if ($current !== null) {
                $spells[] = $current;
            }

            $result[$user->id] = array_map(function (array $spell) use ($calendar) {
                $short = $spell['working_days'] <= self::SHORT_DAYS;
                $start = Carbon::parse($spell['start']);
                $end = Carbon::parse($spell['end']);

                return [
                    'start' => $spell['start'],
                    'end' => $spell['end'],
                    'days' => $spell['days'],
                    'kinds' => array_keys($spell['kinds']),
                    'short' => $short,
                    // A rest day just before, just after, or inside it (Friday + Monday).
                    'next_to_rest' => $short && (
                        ! $calendar->isWorkingDay($start->copy()->subDay())
                        || ! $calendar->isWorkingDay($end->copy()->addDay())
                        || $start->diffInDays($end) + 1 > $spell['working_days']
                    ),
                ];
            }, $spells);
        }

        return $result;
    }

    /**
     * Absence days per employee: date => weight (1 or 0.5) and kind (sick, unjustified).
     *
     * @param  Collection<int, User>  $people
     * @return array<int, array<string, array{weight: float, kind: string}>>
     */
    private function absenceDays(Collection $people, Carbon $from, Carbon $to): array
    {
        $days = [];

        $sickLeaves = Demande::query()
            ->whereIn('user_id', $people->pluck('id')->all())
            ->where('type_conge', LeaveType::Sick)
            ->whereNotIn('etat', LeaveStatus::inactive())
            ->whereDate('date_debut', '<=', $to)
            ->whereDate('date_fin', '>=', $from)
            ->get();

        foreach ($sickLeaves as $leave) {
            $calendar = $this->calculator->forUser($leave->user_id);
            $start = Carbon::parse($leave->date_debut)->startOfDay();
            $end = Carbon::parse($leave->date_fin)->startOfDay();

            for ($day = $start->copy()->max($from)->copy(); $day->lte($end) && $day->lte($to); $day->addDay()) {
                if (! $calendar->isWorkingDay($day)) {
                    continue;
                }
                $weight = 1.0
                    - (($leave->start_half && $day->isSameDay($start)) ? 0.5 : 0.0)
                    - (($leave->end_half && $day->isSameDay($end)) ? 0.5 : 0.0);
                if ($weight > 0) {
                    $days[$leave->user_id][$day->toDateString()] = ['weight' => $weight, 'kind' => 'sick'];
                }
            }
        }

        $since = $this->attendanceFrom($from, $to);
        if ($since !== null) {
            foreach ($this->attendance->days($people, $since, $to) as $userId => $rows) {
                foreach ($rows as $row) {
                    if ($row['status'] === 'absent' && ! isset($days[$userId][$row['date']])) {
                        $days[$userId][$row['date']] = ['weight' => $row['leave_part'] ? 0.5 : 1.0, 'kind' => 'unjustified'];
                    }
                }
            }
        }

        return $days;
    }

    /** First day of the window that attendance tracking covers, or null when it does not. */
    private function attendanceFrom(Carbon $from, Carbon $to): ?Carbon
    {
        $since = $this->attendance->schedule()['since'];

        return $since !== null && $since->lte($to) ? $since->copy()->max($from)->copy() : null;
    }

    /** Share of the window's working days (company calendar) next to a rest day, in %. */
    private function byChanceRate(Carbon $from, Carbon $to): ?float
    {
        $calendar = $this->calculator->forSite(null);
        $working = 0;
        $touching = 0;

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if (! $calendar->isWorkingDay($day)) {
                continue;
            }
            $working++;
            if (! $calendar->isWorkingDay($day->copy()->subDay()) || ! $calendar->isWorkingDay($day->copy()->addDay())) {
                $touching++;
            }
        }

        return $working > 0 ? round($touching / $working * 100, 1) : null;
    }
}
