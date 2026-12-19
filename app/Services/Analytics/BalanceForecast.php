<?php

namespace App\Services\Analytics;

use App\Models\EmploymentContract;
use App\Models\User;
use App\Services\LeaveCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Year-end balance forecast (roadmap 10.4): per active employee, the annual
 * leave that will be carried into next year or lost by 31 December if they go
 * on at their current pace.
 *
 * Definitions (same leave rules as the balances):
 * - Horizon: 31 December, or the end of the contract in force when it ends
 *   earlier this year (part-year contract): days left then are to be taken
 *   before leaving or paid out, not carried over.
 * - Earned by the horizon: the month-by-month allowance up to it (from the
 *   hire date for a mid-year hire).
 * - Pace: allowance days taken so far ÷ months worked so far this year.
 *   Still to come: the larger of the leave already accepted after today and
 *   pace × months left until the horizon.
 * - Carried-in days are used first. Those that expire between today and the
 *   horizon and are not used by then are lost; once expired, only the
 *   carried days actually used count.
 * - Concerned (list and October reminder): days lost, or at least
 *   CONCERNED_DAYS days left at the horizon.
 */
class BalanceForecast
{
    /** A working week: below this, days left are not worth a reminder. */
    public const CONCERNED_DAYS = 5;

    public function __construct(private readonly LeaveCalculator $calculator) {}

    /**
     * The concerned employees, most days at stake first.
     *
     * @param  Collection<int, User>|null  $people  default: every active employee
     * @return list<array<string, mixed>>
     */
    public function concerned(?Collection $people = null): array
    {
        return collect($this->forecast($people))
            ->filter(fn (array $row) => $row['lost'] > 0 || $row['left'] >= self::CONCERNED_DAYS)
            ->sortByDesc(fn (array $row) => $row['lost'] + $row['left'])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, User>|null  $people
     * @return list<array<string, mixed>>
     */
    public function forecast(?Collection $people = null): array
    {
        $today = today();
        $year = $today->year;
        $people ??= User::active()->with(['department:id,name', 'contracts'])->orderBy('name')->get();

        return $people
            ->filter(fn (User $user) => ! $user->hire_date || $user->hire_date->lte($today))
            ->map(fn (User $user) => $this->row($user, $year, $today))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(User $user, int $year, Carbon $today): array
    {
        $calculator = $this->calculator->forUser($user);
        $yearEnd = Carbon::create($year, 12, 31);
        $contractEnd = $this->contractEnd($user, $today, $yearEnd);
        $horizon = $contractEnd ?? $yearEnd;

        $earned = $calculator->earnedDays($user, $year, $horizon);
        $taken = $calculator->usedDaysUntil($user->id, $year, $today);
        $planned = max(0.0, $calculator->usedDaysUntil($user->id, $year, $horizon) - $taken);

        $start = $user->hire_date && $user->hire_date->gt(Carbon::create($year, 1, 1)) ? $user->hire_date->copy() : Carbon::create($year, 1, 1);
        // At least a month, so a recent hire's first day off does not make a wild pace.
        $pace = $taken / max(1.0, $start->floatDiffInMonths($today));
        $toCome = max($planned, $pace * max(0.0, $today->floatDiffInMonths($horizon)));

        // Carried-in days: used first; lost if they expire before the horizon unused.
        $carried = $calculator->carriedOver($user, $year);
        $expiry = $calculator->carryOverExpiry($year);
        $lost = 0.0;
        if ($carried > 0 && $expiry->lt($today)) {
            $usableCarry = $calculator->carryUsed($user, $year);
        } elseif ($carried > 0 && $expiry->lte($horizon)) {
            $plannedByExpiry = max(0.0, $calculator->usedDaysUntil($user->id, $year, $expiry) - $taken);
            $usedByExpiry = $taken + max($plannedByExpiry, $pace * $today->floatDiffInMonths($expiry));
            $lost = max(0.0, $carried - $usedByExpiry);
            $usableCarry = $carried - $lost;
        } else {
            $usableCarry = $carried;
        }

        $available = $earned + $usableCarry;
        $used = min($available, $taken + $toCome);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'department' => $user->department?->name,
            'manager_id' => $user->manager_id,
            'earned' => $earned,
            'carried' => $carried,
            'taken' => $taken,
            'planned' => $planned,
            'pace' => round($pace, 2),
            'forecast_used' => self::half($used),
            // Days left at the horizon: carried into next year, or left when the contract ends.
            'left' => self::half(max(0.0, $available - $used)),
            'lost' => self::half($lost),
            'horizon' => $horizon->toDateString(),
            'contract_ends' => $contractEnd !== null,
        ];
    }

    /** End of the contract in force when it falls between today and 31 December, without a later contract. */
    private function contractEnd(User $user, Carbon $today, Carbon $yearEnd): ?Carbon
    {
        $contract = $user->currentContract();
        if (! $contract instanceof EmploymentContract || $contract->end_date === null) {
            return null;
        }
        $next = $user->contracts->first(fn (EmploymentContract $c) => $c->start_date->gt($contract->start_date));

        return $next === null && $contract->end_date->gte($today) && $contract->end_date->lt($yearEnd)
            ? $contract->end_date->copy()->startOfDay()
            : null;
    }

    /** Rounded down to the half day, like the allowance. */
    private static function half(float $days): float
    {
        return floor($days * 2) / 2;
    }
}
