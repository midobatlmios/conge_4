<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\ShiftTimes;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Turns clock-in / clock-out records into worked time, lateness, absences and
 * overtime, against the hours planned for each person (WorkPlanning): those of
 * their team, or the company's usual hours (Pointage page).
 *
 * Rules (decided with HR):
 * - A shift belongs to the day it starts on: a night from 22:00 to 06:00, its
 *   arrival and its departure the next morning are one day's record.
 *   The planned break is not worked time.
 * - Late: arrival more than the tolerance (10 min by default) after the start;
 *   the whole delay counts (08:41 for 08:30 = 11 min).
 * - Absent: a past working day, while employed and after tracking started,
 *   with no clocking and no leave covering it (sick leave declared counts).
 *   Half a day of leave takes the shift before or after its break.
 * - Overtime, counted per day (Labour Code, art. 201): on a working day, time
 *   worked beyond the planned time, at +25 % by day and +50 % at night
 *   (21:00–06:00); on a day off, or for a shift asked on top of the week, all
 *   time worked, at +50 % by day and +100 % at night.
 * - Planned work on a public holiday (a team that works on them): the time
 *   worked is also counted apart ("holiday"), paid once more (art. 224).
 *   Staying away that day is not an absence.
 *
 * Times are the server's: the app runs in UTC, which is Morocco's legal time
 * all year since 20 September 2026 (decree 2-26-530).
 */
class AttendanceCalculator
{
    /** A departure is clocked at most this long after the arrival; later, it was forgotten. */
    public const LONGEST = 16 * 60;

    /** How long before a shift someone may clock in for it. */
    public const EARLIEST = 4 * 60;

    private const NIGHT_START = 21 * 60;

    private const NIGHT_END = 6 * 60;

    private ?array $schedule = null;

    private ?int $scheduleCompanyId = null;

    public function __construct(private readonly WorkPlanning $planning) {}

    /**
     * The company's usual hours in minutes after midnight, and its rules.
     *
     * @return array{start: int, lunch_start: int, lunch_end: int, end: int, tolerance: int, since: ?Carbon, expected: int}
     */
    public function schedule(): array
    {
        // Cached for the company it was read for: never reused for another one.
        $companyId = app(CurrentCompany::class)->id();
        if ($this->schedule !== null && $this->scheduleCompanyId === $companyId) {
            return $this->schedule;
        }

        $this->scheduleCompanyId = $companyId;
        $company = CompanySetting::current();
        $usual = $this->planning->usual();

        return $this->schedule = [
            'start' => $usual->start,
            'lunch_start' => $usual->breakStart,
            'lunch_end' => $usual->breakEnd,
            'end' => $usual->end,
            'tolerance' => $company->late_tolerance_minutes ?? 10,
            'since' => $company->attendance_started_on ? Carbon::parse($company->attendance_started_on)->startOfDay() : null,
            'expected' => $usual->length(),
        ];
    }

    /** Forget the cached schedule (after HR changes it, and in tests). */
    public function refresh(): void
    {
        $this->schedule = null;
    }

    /** Tracking has started (HR set a start date that has come). */
    public function isTracking(?CarbonInterface $on = null): bool
    {
        $since = $this->schedule()['since'];

        return $since !== null && $since->lte($on ?? today());
    }

    /**
     * An arrival, in minutes from the midnight its shift's day starts at: after
     * the next midnight for someone very late for a night, before this one for
     * someone early for a shift that starts at 00:00.
     */
    public static function arrival(string $clockIn, ?ShiftTimes $shift): int
    {
        $in = ShiftTimes::minutes($clockIn);

        return match (true) {
            $shift === null => $in,
            $in < $shift->end - ShiftTimes::DAY => $in + ShiftTimes::DAY,
            $in - ShiftTimes::DAY >= $shift->start - self::EARLIEST => $in - ShiftTimes::DAY,
            default => $in,
        };
    }

    /** The first moment a clock shows this time after an arrival. */
    public static function departure(string $clockOut, int $in): int
    {
        $after = (ShiftTimes::minutes($clockOut) - $in) % ShiftTimes::DAY;

        return $in + ($after < 0 ? $after + ShiftTimes::DAY : $after);
    }

    /**
     * Whether a departure earlier on the clock than the arrival can be the next
     * day's: not long after the planned end, or before 06:00 on a day off.
     */
    public static function endsNextDay(string $clockIn, string $clockOut, ?ShiftTimes $shift): bool
    {
        return ShiftTimes::minutes($clockOut) < ShiftTimes::minutes($clockIn)
            && ShiftTimes::minutes($clockOut) + ShiftTimes::DAY <= ($shift?->end ?? ShiftTimes::DAY) + 6 * 60;
    }

    /**
     * Every day of a period for some employees.
     *
     * @param  Collection<int, User>  $people
     * @return array<int, list<array<string, mixed>>> Days by user id
     */
    public function days(Collection $people, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $ids = $people->pluck('id')->all();

        $records = AttendanceRecord::whereIn('user_id', $ids)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->keyBy(fn (AttendanceRecord $r) => $r->date->toDateString()));

        $leaves = Demande::whereIn('user_id', $ids)->awayBetween($from, $to)->get()->groupBy('user_id');

        $result = [];
        foreach ($people as $person) {
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                $result[$person->id][] = $this->day(
                    $person,
                    $day->copy(),
                    $records[$person->id][$day->toDateString()] ?? null,
                    $leaves[$person->id] ?? collect(),
                );
            }
        }

        return $result;
    }

    /**
     * One employee's day.
     *
     * @param  Collection<int, Demande>  $leaves  their leave around that day
     * @return array<string, mixed>
     */
    public function day(User $person, Carbon $day, ?AttendanceRecord $record, Collection $leaves): array
    {
        $s = $this->schedule();
        $today = today();
        $planned = $this->planning->dayOf($person, $day);
        $shift = $planned->shift;
        $working = $planned->isWorkingDay();
        $tracked = $s['since'] !== null && $day->gte($s['since'])
            && (! $person->hire_date || $person->hire_date->lte($day))
            && (! $person->deactivated_at || $person->deactivated_at->copy()->startOfDay()->gt($day));

        [$leave, $part] = $this->leaveOn($leaves, $day);
        // The part of the shift expected at work: null when none.
        $window = match (true) {
            $shift === null, $planned->extra, $part === 'full' => null,
            $part === 'morning_off' => [$shift->breakEnd, $shift->end],
            $part === 'afternoon_off' => [$shift->start, $shift->breakStart],
            default => [$shift->start, $shift->end],
        };
        // A public holiday only counts for those who came.
        $expected = $window === null || (! $working && ! $record) ? 0 : $shift->between($window[0], $window[1]);

        $row = [
            'date' => $day->toDateString(),
            'working_day' => $shift !== null,
            // The hours planned, when they are not the company's usual ones.
            'shift' => $planned->usual ? null : $shift?->present(),
            // When they were or are expected.
            'starts' => $window === null ? null : ShiftTimes::time($window[0]),
            'extra' => $planned->extra,
            'tracked' => $tracked,
            'leave' => $leave?->type_conge->value,
            'leave_part' => $part,
            'clock_in' => $record?->clock_in,
            'clock_out' => $record?->clock_out,
            'source' => $record?->source,
            'expected' => $tracked ? $expected : 0,
            'worked' => 0,
            'late' => 0,
            'overtime' => ['25' => 0, '50' => 0, '100' => 0],
            'holiday' => 0,
            'missing_out' => false,
            'status' => 'not_tracked',
        ];

        if (! $tracked) {
            return $row;
        }

        if (! $record) {
            $row['status'] = match (true) {
                $shift === null => 'rest',
                $part === 'full' => $working ? 'leave' : 'rest',
                $day->gt($today) => 'future',
                // Last night's shift is not over before this morning.
                $day->isSameDay($today), now()->lt($day->copy()->addMinutes($shift->end)) => 'not_yet',
                $working => 'absent',
                default => 'rest',
            };

            return $row;
        }

        $in = self::arrival($record->clock_in, $shift);
        if ($window !== null && $in - $window[0] > $s['tolerance']) {
            $row['late'] = $in - $window[0];
        }

        if ($record->clock_out === null) {
            // Still at work, or since last evening; otherwise a departure is missing, to correct.
            $row['missing_out'] = ! $day->isSameDay($today) && now()->gte($day->copy()->addMinutes($in + self::LONGEST));
            $row['status'] = $row['missing_out'] ? 'missing_out' : 'in_progress';

            return $row;
        }

        $out = self::departure($record->clock_out, $in);
        $row['status'] = 'present';
        $row['worked'] = $shift?->between($in, $out) ?? $out - $in;

        // A day off, a shift on top of the week, or a public holiday worked during a leave.
        if ($shift === null || $planned->extra || ($planned->holiday && $window === null)) {
            $night = min($row['worked'], $this->nightMinutes($in, $out));
            $row['overtime'] = ['25' => 0, '50' => $row['worked'] - $night, '100' => $night];

            return $row;
        }

        if ($planned->holiday) {
            $row['holiday'] = $row['worked'];
        }
        $extra = max(0, $row['worked'] - $expected);
        if ($extra > 0) {
            // The time after the shift first, then the time before it.
            $after = min($extra, max(0, $out - ($window[1] ?? $in)));
            $before = $extra - $after;
            $night = $this->nightMinutes($out - $after, $out) + $this->nightMinutes($in, $in + $before);
            $row['overtime'] = ['25' => $extra - $night, '50' => $night, '100' => 0];
        }

        return $row;
    }

    /**
     * Totals of a list of days.
     *
     * @param  list<array<string, mixed>>  $days
     * @return array<string, int>
     */
    public function totals(array $days): array
    {
        $days = collect($days);

        return [
            'expected' => $days->sum('expected'),
            'worked' => $days->sum('worked'),
            'present_days' => $days->whereIn('status', ['present', 'missing_out', 'in_progress'])->count(),
            'absent_days' => $days->where('status', 'absent')->count(),
            'late_days' => $days->where('late', '>', 0)->count(),
            'late_minutes' => $days->sum('late'),
            'missing_out' => $days->where('missing_out', true)->count(),
            'overtime_25' => $days->sum('overtime.25'),
            'overtime_50' => $days->sum('overtime.50'),
            'overtime_100' => $days->sum('overtime.100'),
            'holiday' => $days->sum('holiday'),
        ];
    }

    /**
     * The leave covering a day and which part of it (Demande::partOn()).
     *
     * @return array{0: ?Demande, 1: ?string}
     */
    private function leaveOn(Collection $leaves, Carbon $day): array
    {
        foreach ($leaves as $leave) {
            if (($part = $leave->partOn($day)) !== null) {
                return [$leave, $part];
            }
        }

        return [null, null];
    }

    /** Minutes between two times that fall at night (21:00–06:00), from the night before to the one after. */
    private function nightMinutes(int $from, int $to): int
    {
        $minutes = 0;
        for ($day = -ShiftTimes::DAY; $day <= ShiftTimes::DAY; $day += ShiftTimes::DAY) {
            $minutes += max(0, min($to, $day + ShiftTimes::DAY + self::NIGHT_END) - max($from, $day + self::NIGHT_START));
        }

        return $minutes;
    }
}
