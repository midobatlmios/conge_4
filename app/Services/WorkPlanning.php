<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Holiday;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkPeriod;
use App\Models\WorkTeamMember;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use App\Support\PlannedDay;
use App\Support\ShiftTimes;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Who works when (roadmap 7.10). For someone's day, the first that applies:
 *  1. the day changed for them (ShiftChange);
 *  2. the cycle their team follows (WorkPeriod);
 *  3. the cycle of everyone without a team (a WorkPeriod without a team);
 *  4. the company's usual hours (Pointage page), on the working days of its
 *     leave rules, public holidays excepted.
 *
 * Leave, attendance, overtime and pay all read it here, so they always agree.
 * One per request (AppServiceProvider): what it reads is kept until a model
 * it depends on is saved.
 */
class WorkPlanning
{
    /** @var array<int, array<int, list<array<string, mixed>>>> By company, then team (0: no team), newest first. */
    private array $periods = [];

    /** @var array<int, array<int, list<array{team: int, from: string, to: string|null}>>> By company, then person. */
    private array $members = [];

    /** @var array<int, array{0: string, 1: string}|false> First and last changed day, by company; false: none. */
    private array $changedDays = [];

    /** @var array<int, array<int, true>> Who has a changed day, by company then person. */
    private array $changedPeople = [];

    /** @var array<string, array<int, array<string, array{shift: ?ShiftTimes, extra: bool}>>> By company and month, then person, then day. */
    private array $changes = [];

    /** @var array<int, ShiftTimes> By company. */
    private array $usual = [];

    public function __construct(private readonly CurrentCompany $current) {}

    public function flush(): void
    {
        $this->periods = $this->members = $this->changedDays = $this->changedPeople = $this->changes = $this->usual = [];
    }

    /** The company's usual hours, for everyone nothing else is planned for. */
    public function usual(): ShiftTimes
    {
        return $this->usual[$this->current->idOrFail()] ??= (function () {
            $company = CompanySetting::current();

            return ShiftTimes::from([
                'name' => "Horaire de l'entreprise",
                'starts_at' => $company->work_start ?: '08:30',
                'ends_at' => $company->work_end ?: '18:00',
                'break_start' => $company->lunch_start ?: '12:30',
                'break_end' => $company->lunch_end ?: '14:00',
            ]);
        })();
    }

    /** Whether the company plans anything beyond its usual hours. */
    public function used(): bool
    {
        return $this->periods() !== [] || $this->changedDays() !== false;
    }

    public function dayOf(User $person, CarbonInterface $day): PlannedDay
    {
        return $this->day($day, $person->id, $person->site_id);
    }

    /**
     * What is planned on a day, for someone or for anyone without a team.
     *
     * @param  int|null  $siteId  whose local public holidays count too
     */
    public function day(CarbonInterface $day, ?int $userId = null, ?int $siteId = null): PlannedDay
    {
        $change = $userId === null ? null : $this->change($userId, $day->format('Y-m-d'));
        if ($change === null) {
            return $this->unchanged($day, $userId, $siteId);
        }
        $works = $change['shift'] !== null;
        $holiday = $this->isHoliday($day->format('Y-m-d'), $siteId);

        return new PlannedDay($change['shift'], $holiday && $works && ! $change['extra'], $works && $change['extra'], changed: true, usual: false);
    }

    /** What is planned on a day before any change made for that person. */
    public function unchanged(CarbonInterface $day, ?int $userId = null, ?int $siteId = null): PlannedDay
    {
        $date = $day->format('Y-m-d');
        $holiday = $this->isHoliday($date, $siteId);
        $team = $userId === null ? null : $this->teamOn($userId, $date);
        $period = ($team === null ? null : $this->period($team, $date)) ?? $this->period(0, $date);
        if ($period === null) {
            $works = ! $holiday && in_array($day->isoWeekday(), LeaveRules::get('working_days'), true);

            return new PlannedDay($works ? $this->usual() : null);
        }

        $version = $this->version($period, $date);
        $shift = $version['days'][($this->number($date) - $period['origin']) % count($version['days'])];
        if ($holiday && ! $version['works_holidays']) {
            $shift = null;
        }

        return new PlannedDay($shift, $holiday && $shift !== null, usual: false);
    }

    /**
     * What a team (null: everyone without one) follows from a day on, stretch
     * by stretch; a stretch without a cycle is left out.
     *
     * @return list<array{period: int, cycle: string, from: string, to: string|null}>
     */
    public function timeline(?int $team, string $since): array
    {
        $periods = $this->periods()[$team ?? 0] ?? [];
        // It can only change on these days.
        $days = collect($periods)
            ->flatMap(fn (array $period) => [$period['from'], $period['to'] === null ? null : Carbon::parse($period['to'])->addDay()->toDateString()])
            ->push($since)->filter(fn (?string $day) => $day !== null && $day >= $since)->unique()->sort()->values();

        $stretches = [];
        foreach ($days as $i => $day) {
            $period = $this->period($team ?? 0, $day);
            if ($period === null) {
                continue;
            }
            $to = isset($days[$i + 1]) ? Carbon::parse($days[$i + 1])->subDay()->toDateString() : null;
            $last = array_key_last($stretches);
            if ($last !== null && $stretches[$last]['period'] === $period['id'] && $stretches[$last]['to'] === Carbon::parse($day)->subDay()->toDateString()) {
                $stretches[$last]['to'] = $to;
            } else {
                $stretches[] = ['period' => $period['id'], 'cycle' => $period['cycle'], 'from' => $day, 'to' => $to];
            }
        }

        return $stretches;
    }

    /** Whether someone's days may differ from those of everyone without a team. */
    public function hasOwnDays(int $userId): bool
    {
        return isset($this->members()[$userId]) || isset($this->changedPeople()[$userId]);
    }

    /** The team someone is in on a day, or null. */
    public function teamOn(int $userId, string $date): ?int
    {
        foreach ($this->members()[$userId] ?? [] as $member) {
            if ($member['from'] <= $date && ($member['to'] === null || $member['to'] >= $date)) {
                return $member['team'];
            }
        }

        return null;
    }

    public function isHoliday(string $date, ?int $siteId = null): bool
    {
        $holidays = Holiday::keys($siteId);

        return in_array(substr($date, 5), $holidays, true) || in_array($date, $holidays, true);
    }

    /**
     * Someone's working days for the browser (lib/leave.ts), or those of
     * everyone without a team; null: the company's usual week. Each cycle is a
     * string of 1 (at work) and 0 read from its first day; the first cycle
     * covering a day applies.
     *
     * @return array{cycles: list<array{from: string, to: string|null, days: string}>, changes: array<string, bool>}|null
     */
    public function calendarOf(?User $person = null): ?array
    {
        $since = today()->subYear()->toDateString();
        $cycles = [];

        foreach ([...($person === null ? [] : $this->members()[$person->id] ?? []), ['team' => 0, 'from' => $since, 'to' => null]] as $member) {
            foreach ($this->periods()[$member['team']] ?? [] as $period) {
                foreach ($period['versions'] as $version) {
                    $from = max($member['from'], $version['from'], $since);
                    $to = collect([$member['to'], $version['to']])->filter()->min();
                    if ($to !== null && $to < $from) {
                        continue;
                    }
                    $length = count($version['days']);
                    $first = ($this->number($from) - $period['origin']) % $length;
                    $cycles[] = ['from' => $from, 'to' => $to, 'days' => implode('', array_map(
                        fn (int $i) => $version['days'][($first + $i) % $length] === null ? '0' : '1',
                        range(0, $length - 1),
                    ))];
                }
            }
        }

        // Asked on every page for the reader: read who has changes only if it is known already (many people at once).
        $known = $this->changedPeople[$this->current->idOrFail()] ?? null;
        $changes = $person === null || $this->changedDays() === false || ($known !== null && ! isset($known[$person->id])) ? [] : ShiftChange::query()
            ->where('user_id', $person->id)->where('date', '>=', $since)->orderBy('date')->get()
            ->mapWithKeys(fn (ShiftChange $change) => [$change->date->toDateString() => $change->shift !== null && ! $change->extra])
            ->all();

        return $cycles === [] && $changes === [] ? null : ['cycles' => $cycles, 'changes' => $changes];
    }

    /** @return array<string, mixed>|null The period a team (0: no team) follows on a day: the one that started last. */
    private function period(int $team, string $date): ?array
    {
        foreach ($this->periods()[$team] ?? [] as $period) {
            if ($period['from'] <= $date && ($period['to'] === null || $period['to'] >= $date)) {
                return $period;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed> Its hours on a day.
     */
    private function version(array $period, string $date): array
    {
        foreach ($period['versions'] as $version) {
            if ($version['to'] === null || $version['to'] >= $date) {
                return $version;
            }
        }

        return end($period['versions']);
    }

    /** @return array<int, list<array<string, mixed>>> */
    private function periods(): array
    {
        return $this->periods[$this->current->idOrFail()] ??= WorkPeriod::query()
            ->orderByDesc('starts_on')->orderByDesc('id')->get()
            ->groupBy(fn (WorkPeriod $period) => $period->work_team_id ?? 0)
            ->map(fn ($periods) => $periods->map(fn (WorkPeriod $period) => [
                'id' => $period->id,
                'cycle' => $period->versions[array_key_last($period->versions)]['name'],
                'from' => $period->starts_on->toDateString(),
                'to' => $period->ends_on?->toDateString(),
                // The day the cycle would have begun on, so that any later day gives its place in it.
                'origin' => $this->number($period->starts_on->toDateString()) - $period->first_day,
                'versions' => $this->versions($period),
            ])->values()->all())
            ->all();
    }

    /** @return list<array{from: string, to: string|null, works_holidays: bool, days: list<ShiftTimes|null>}> */
    private function versions(WorkPeriod $period): array
    {
        $versions = $period->versions;

        return array_map(function (int $i) use ($versions, $period) {
            $shifts = array_map(ShiftTimes::from(...), $versions[$i]['shifts']);
            $next = $versions[$i + 1]['from'] ?? null;

            return [
                'from' => $versions[$i]['from'],
                'to' => $next === null ? $period->ends_on?->toDateString() : Carbon::parse($next)->subDay()->toDateString(),
                'works_holidays' => $versions[$i]['works_holidays'],
                'days' => array_map(fn (?int $id) => $id === null ? null : $shifts[$id], $versions[$i]['days']),
            ];
        }, array_keys($versions));
    }

    /** @return array<int, list<array{team: int, from: string, to: string|null}>> */
    private function members(): array
    {
        // Without models: the whole company, on every page.
        return $this->members[$this->current->idOrFail()] ??= WorkTeamMember::query()
            ->orderByDesc('starts_on')->orderByDesc('id')->toBase()->get(['user_id', 'work_team_id', 'starts_on', 'ends_on'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->map(fn (object $member) => [
                'team' => (int) $member->work_team_id,
                'from' => substr($member->starts_on, 0, 10),
                'to' => $member->ends_on === null ? null : substr($member->ends_on, 0, 10),
            ])->values()->all())
            ->all();
    }

    /** @return array{shift: ?ShiftTimes, extra: bool}|null */
    private function change(int $userId, string $date): ?array
    {
        $changed = $this->changedDays();
        if ($changed === false || $date < $changed[0] || $date > $changed[1]) {
            return null;
        }

        $month = substr($date, 0, 7);
        $changes = $this->changes["{$this->current->idOrFail()}:{$month}"] ??= $this->changesOf($month);

        return $changes[$userId][$date] ?? null;
    }

    /** @return array<int, array<string, array{shift: ?ShiftTimes, extra: bool}>> */
    private function changesOf(string $month): array
    {
        $first = Carbon::parse("{$month}-01");
        $changes = [];
        foreach (ShiftChange::query()->where('date', '>=', $first->toDateString())->where('date', '<', $first->copy()->addMonth()->toDateString())->get() as $change) {
            $changes[$change->user_id][$change->date->toDateString()] = ['shift' => $change->times(), 'extra' => $change->extra];
        }

        return $changes;
    }

    /** @return array{0: string, 1: string}|false Read from both ends of an index: it costs the same however many days were changed. */
    private function changedDays(): array|false
    {
        return $this->changedDays[$this->current->idOrFail()] ??= (function () {
            $first = ShiftChange::query()->toBase()->min('date');

            return $first === null ? false : [substr($first, 0, 10), substr(ShiftChange::query()->toBase()->max('date'), 0, 10)];
        })();
    }

    /** @return array<int, true> */
    private function changedPeople(): array
    {
        return $this->changedPeople[$this->current->idOrFail()] ??= $this->changedDays() === false ? []
            : array_fill_keys(ShiftChange::query()->toBase()->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all(), true);
    }

    /** Days since 1970, to count days without a calendar. */
    private function number(string $date): int
    {
        return intdiv((int) strtotime("{$date} UTC"), 86400);
    }
}
