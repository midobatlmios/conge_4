<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Support\PlannedDay;
use App\Support\ShiftTimes;
use Illuminate\Support\Carbon;

/**
 * The arrival / departure button: the day someone clocks for right now, and
 * which of the two comes next. That day is today, except around midnight: the
 * shift that started yesterday, or the one that starts at 00:00 tomorrow.
 */
class TimeClock
{
    /** Someone who did not clock out is no longer at work this long before their next shift. */
    private const BEFORE_NEXT = 2 * 60;

    public function __construct(private readonly WorkPlanning $planning) {}

    /**
     * @return array{date: Carbon, planned: PlannedDay, record: AttendanceRecord|null, action: 'in'|'out'|null, opens_at: string|null}
     */
    public function now(User $person): array
    {
        $minute = now()->hour * 60 + now()->minute;
        $records = AttendanceRecord::query()->where('user_id', $person->id)
            ->whereDate('date', '>=', today()->subDay())->whereDate('date', '<=', today()->addDay())
            ->get()->keyBy(fn (AttendanceRecord $record) => $record->date->toDateString());
        [$yesterday, $today, $tomorrow] = array_map(function (int $offset) use ($person, $records) {
            $date = today()->addDays($offset);

            return [
                'date' => $date,
                'planned' => $this->planning->dayOf($person, $date),
                'record' => $records[$date->toDateString()] ?? null,
                'action' => null,
                'opens_at' => null,
            ];
        }, [-1, 0, 1]);

        // At work: the departure of the shift they started.
        foreach ([$tomorrow, $today, $yesterday] as $day) {
            if ($day['record'] && $day['record']->clock_out === null && ($day !== $yesterday || $this->stillThere($yesterday, $today, $minute))) {
                return [...$day, 'action' => 'out'];
            }
        }

        // Last night's shift is not over: they arrive late for it, or left early.
        $last = $yesterday['planned']->shift;
        if ($last !== null && $minute < $last->end - ShiftTimes::DAY) {
            return [...$yesterday, 'action' => $yesterday['record'] ? null : 'in'];
        }

        // Tomorrow's starts just after midnight, and today's is over.
        $next = $tomorrow['planned']->shift;
        if ($next !== null && $minute >= $next->start + ShiftTimes::DAY - AttendanceCalculator::EARLIEST && $minute >= ($today['planned']->shift?->end ?? 0)) {
            return [...$tomorrow, 'action' => $tomorrow['record'] ? null : 'in'];
        }

        if ($today['record']) {
            return $today;
        }

        // One record a day: leaving a night, nobody should clock in for the next one by mistake.
        $opens = $today['planned']->usual ? 0 : ($today['planned']->shift?->start ?? 0) - AttendanceCalculator::EARLIEST;

        return $minute < $opens
            ? [...$today, 'opens_at' => ShiftTimes::time($opens)]
            : [...$today, 'action' => 'in'];
    }

    /**
     * Whether yesterday's arrival without a departure is still going on, or was
     * simply forgotten.
     *
     * @param  array{planned: PlannedDay, record: AttendanceRecord}  $yesterday
     * @param  array{planned: PlannedDay}  $today
     */
    private function stillThere(array $yesterday, array $today, int $minute): bool
    {
        // Counted from yesterday's midnight.
        $minute += ShiftTimes::DAY;
        $shift = $yesterday['planned']->shift;
        $in = AttendanceCalculator::arrival($yesterday['record']->clock_in, $shift);
        if ($minute >= $in + AttendanceCalculator::LONGEST) {
            return false;
        }

        $next = $today['planned']->shift;
        $left = $next === null ? null : $next->start + ShiftTimes::DAY - self::BEFORE_NEXT;

        return $left === null || $minute < $left || $left <= ($shift?->end ?? $in);
    }
}
