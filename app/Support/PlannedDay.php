<?php

namespace App\Support;

/** What is planned for someone on a day (App\Services\WorkPlanning). */
final readonly class PlannedDay
{
    public function __construct(
        /** The hours to work; null: a day off. */
        public ?ShiftTimes $shift,
        /** A public holiday where the person works. */
        public bool $holiday = false,
        /** A shift asked on top of the usual week: every hour is overtime, at the rates of a day off. */
        public bool $extra = false,
        /** Changed for this person and this day only. */
        public bool $changed = false,
        /** The company's single schedule: no team, no dated hours, no change. */
        public bool $usual = true,
    ) {}

    /**
     * An ordinary working day: it counts as a day of leave, and being away
     * without a reason is an absence. A public holiday never is one, even for
     * a team that works on it (Labour Code, art. 235 and 236).
     */
    public function isWorkingDay(): bool
    {
        return $this->shift !== null && ! $this->holiday && ! $this->extra;
    }
}
