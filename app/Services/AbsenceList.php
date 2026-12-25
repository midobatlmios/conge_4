<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Demande;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who is away, day by day, for connected programs (T7): on leave
 * (Demande::awayBetween()) or, when the company clocks in, missing without one
 * (AttendanceCalculator). Only on days they were due to work: a Sunday or a
 * public holiday in the middle of a leave is not an absence.
 */
class AbsenceList
{
    /** Away without a leave, in place of the leave. */
    private const UNJUSTIFIED = false;

    public function __construct(private readonly WorkPlanning $planning, private readonly AttendanceCalculator $attendance) {}

    /**
     * One line for each person, day and part of it, in that order: 'full',
     * 'morning' or 'afternoon'. Without $reasons, a morning of leave and an
     * afternoon missed make one full day: two lines would say there are two.
     *
     * @param  Collection<int, User>  $people  with their departures
     * @return list<array{person: User, date: string, part: string, leave: Demande|null}>
     */
    public function days(Collection $people, CarbonInterface $from, CarbonInterface $to, bool $reasons): array
    {
        $days = [];
        for ($day = Carbon::parse($from)->startOfDay(); $day->lte($to); $day->addDay()) {
            $days[$day->toDateString()] = $day->copy();
        }
        $ids = $people->pluck('id')->all();
        $leaves = $this->leavesByDay($ids, $from, $to, $days);
        // Nobody can be missing already on a day to come, nor before the company clocked in.
        $clocksIn = $from->lte(today()) && $this->attendance->isTracking($to);
        $came = $clocksIn ? $this->clockedIn($ids, $from, $to) : [];

        $lines = [];
        foreach ($people as $person) {
            foreach ($days as $date => $day) {
                $theirs = $leaves[$person->id][$date] ?? [];
                $maybeMissing = $clocksIn && ! isset($came[$person->id][$date]);
                if (($theirs === [] && ! $maybeMissing) || ! $this->isEmployed($person, $day) || ! $this->planning->dayOf($person, $day)->isWorkingDay()) {
                    continue;
                }

                [$morning, $afternoon] = $this->causes($person, $day, $theirs, $maybeMissing);
                $together = $morning === $afternoon || (! $reasons && $morning !== null && $afternoon !== null);
                foreach ($together ? ['full' => $morning] : ['morning' => $morning, 'afternoon' => $afternoon] as $part => $cause) {
                    if ($cause !== null) {
                        $lines[] = ['person' => $person, 'date' => $date, 'part' => $part, 'leave' => $cause ?: null];
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * Why someone is away in the morning and in the afternoon: a leave,
     * UNJUSTIFIED, or null when they are at work.
     *
     * @param  list<Demande>  $leaves  on that day
     * @return array{0: Demande|false|null, 1: Demande|false|null}
     */
    private function causes(User $person, Carbon $day, array $leaves, bool $maybeMissing): array
    {
        [$morning, $afternoon] = [null, null];
        foreach ($leaves as $leave) {
            $part = $leave->partOn($day);
            $morning ??= $part === 'afternoon_off' ? null : $leave;
            $afternoon ??= $part === 'morning_off' ? null : $leave;
        }

        if ($maybeMissing && ($morning === null || $afternoon === null)
            && $this->attendance->day($person, $day->copy(), null, collect($leaves))['status'] === 'absent') {
            $morning ??= self::UNJUSTIFIED;
            $afternoon ??= self::UNJUSTIFIED;
        }

        return [$morning, $afternoon];
    }

    /** Hired already and not gone yet: a leave may have been booked for later. */
    private function isEmployed(User $person, Carbon $day): bool
    {
        $lastDay = $person->departures->first()?->last_day;

        return ($person->hire_date === null || $person->hire_date->lte($day))
            && ($person->deactivated_at === null || $person->deactivated_at->gte($day))
            && ($lastDay === null || $lastDay->gte($day));
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, Carbon>  $days
     * @return array<int, array<string, list<Demande>>> By person, then day.
     */
    private function leavesByDay(array $ids, CarbonInterface $from, CarbonInterface $to, array $days): array
    {
        $byDay = [];
        foreach (Demande::query()->whereIn('user_id', $ids)->awayBetween($from, $to)->orderBy('date_debut')->orderBy('id')->get() as $leave) {
            foreach ($days as $date => $day) {
                if ($leave->partOn($day) !== null) {
                    $byDay[$leave->user_id][$date][] = $leave;
                }
            }
        }

        return $byDay;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, true>> By person, the days they came.
     */
    private function clockedIn(array $ids, CarbonInterface $from, CarbonInterface $to): array
    {
        $days = [];
        foreach (AttendanceRecord::query()->whereIn('user_id', $ids)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->toBase()->get(['user_id', 'date']) as $record) {
            $days[(int) $record->user_id][substr($record->date, 0, 10)] = true;
        }

        return $days;
    }
}
