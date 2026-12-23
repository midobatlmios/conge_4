<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkShift;
use App\Models\WorkTeam;

/** Shifts, cycles and teams for the tests of the planning (7.10) and of what reads it. */
trait PlansShifts
{
    protected function shift(string $name, string $from, string $to, ?string $breakStart = null, ?string $breakEnd = null): WorkShift
    {
        return WorkShift::create(['name' => $name, 'color' => 'sky', 'starts_at' => $from, 'ends_at' => $to, 'break_start' => $breakStart, 'break_end' => $breakEnd]);
    }

    /** 2×8: a week of mornings then a week of afternoons, Monday to Saturday. */
    protected function twoShifts(array $attributes = []): WorkCycle
    {
        $morning = $this->shift('Matin', '06:00', '14:00')->id;
        $afternoon = $this->shift('Après-midi', '14:00', '22:00')->id;

        return WorkCycle::create(['name' => '2×8', 'weekly' => true, ...$attributes,
            'days' => [...array_fill(0, 6, $morning), null, ...array_fill(0, 6, $afternoon), null]]);
    }

    /** The same shift on the first days of every week. */
    protected function weekOf(WorkShift $shift, int $days = 5, bool $worksHolidays = false): WorkCycle
    {
        return WorkCycle::create(['name' => "{$shift->name} {$days} jours", 'weekly' => true, 'works_holidays' => $worksHolidays,
            'days' => [...array_fill(0, $days, $shift->id), ...array_fill(0, 7 - $days, null)]]);
    }

    /** Someone in a team of their own that follows a cycle since a Monday. */
    protected function plan(User $user, WorkCycle $cycle, string $from = '2026-06-01', int $firstDay = 0): WorkTeam
    {
        $team = WorkTeam::create(['name' => 'Équipe '.(WorkTeam::count() + 1)]);
        $team->join($user, $from);
        $cycle->assign($team, $from, firstDay: $firstDay);

        return $team;
    }
}
