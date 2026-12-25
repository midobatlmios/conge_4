<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Demande;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Leave-day arithmetic: working days, the yearly allowance and what each
 * request takes from it. Rules come from config/conge.php; public holidays
 * from the holidays table (managed in the admin UI).
 */
class LeaveCalculator
{
    /** The site whose local holidays count (null: national holidays only). */
    private ?int $siteId = null;

    /** Whose planning gives the working days (null: the company's usual week). */
    private ?int $userId = null;

    /** Already set to a site (forSite / forUser). */
    private bool $scoped = false;

    /** The user, when their requests were read with everyone's (balancesOf()); null: they are read when needed. */
    private ?User $person = null;

    /** @var Collection<int, Demande>|null All the bookedRequests() of that person. */
    private ?Collection $booked = null;

    /** @var array<int, Collection<int, array{start: Carbon, days: float, beforeExpiry: float, opening?: bool}>> What acceptedInYear() answers for that person, by year. */
    private array $accepted = [];

    /** @var array<int, array<int, int|null>> Site of each user, loaded once per company. */
    private static array $userSites = [];

    /** The same calculator, counting the holidays of a site. */
    public function forSite(?int $siteId): static
    {
        $copy = clone $this;
        $copy->siteId = $siteId;
        $copy->userId = null;
        $copy->scoped = true;
        [$copy->person, $copy->booked, $copy->accepted] = [null, null, []];

        return $copy;
    }

    /** The same calculator, counting the working days of a user: their planning (7.10) and their site's holidays. */
    public function forUser(User|int|null $user): static
    {
        if ($user === null) {
            return $this->forSite(null);
        }
        if ($user instanceof User) {
            $copy = $this->forSite($user->site_id);
            $copy->userId = $user->id;

            return $copy;
        }
        // Per company: the map only holds the current company's people.
        $sites = self::$userSites[app(CurrentCompany::class)->idOrFail()] ??= User::pluck('site_id', 'id')->all();

        $copy = $this->forSite($sites[$user] ?? null);
        $copy->userId = $user;

        return $copy;
    }

    /** Forget the cached user → site map (after a site change, and in tests). */
    public static function flushUserSites(): void
    {
        self::$userSites = [];
    }

    /** Annual leave earned over a full calendar year, before any seniority bonus. */
    public function maxDaysPerYear(): int
    {
        return (int) LeaveRules::get('max_days_per_year');
    }

    /**
     * Days a user earns over the whole of a year: the base allowance plus the
     * seniority bonus for every full block of service years on 1 January, capped.
     * Without a hire date (older accounts) there is no bonus.
     */
    public function annualEntitlement(User $user, int $year): float
    {
        $base = (float) $this->maxDaysPerYear();

        if (! $user->hire_date) {
            return $base;
        }

        $years = max(0, (int) floor($user->hire_date->diffInYears(Carbon::create($year, 1, 1), false)));
        $bonus = intdiv($years, (int) LeaveRules::get('seniority_years')) * (float) LeaveRules::get('seniority_bonus_days');

        return min($base + $bonus, (float) LeaveRules::get('max_days_with_seniority'));
    }

    /**
     * Days earned in a year by a given date: one twelfth of the year's entitlement
     * at the end of each full month worked (from 1 January, or the hire date if
     * later), rounded down to the half day.
     */
    public function earnedDays(User $user, int $year, CarbonInterface|string $asOf): float
    {
        $yearStart = Carbon::create($year, 1, 1);
        $from = $user->hire_date && $user->hire_date->gt($yearStart)
            ? $user->hire_date->copy()->startOfDay()
            : $yearStart;
        // The day after $asOf, so a month ending on $asOf counts as completed.
        $until = Carbon::parse($asOf)->startOfDay()->min(Carbon::create($year, 12, 31))->addDay();

        if ($until->lte($from)) {
            return 0.0;
        }

        $months = (int) floor($from->diffInMonths($until));
        $entitlement = $this->annualEntitlement($user, $year);

        return min($entitlement, floor($months * $entitlement / 12 * 2) / 2);
    }

    /** Date from which annual leave may be taken (6 months after hiring), or null if unknown. */
    public function eligibleFrom(User $user): ?Carbon
    {
        return $user->hire_date?->copy()->addMonthsNoOverflow((int) LeaveRules::get('eligibility_months'));
    }

    /** Whether this leave starts before the user may take annual leave. */
    public function startsBeforeEligibility(User $user, LeaveType $type, string $start): bool
    {
        $eligibleFrom = $this->eligibleFrom($user);

        return $eligibleFrom !== null
            && in_array($type->value, LeaveRules::get('counted_types'), true)
            && Carbon::parse($start)->lt($eligibleFrom);
    }

    /** Maximum working days for a fixed-length leave type (mariage, naissance, décès), or null. */
    public function typeLimit(LeaveType $type): ?int
    {
        return LeaveRules::get('type_limits')[$type->value] ?? null;
    }

    /** Whether a leave type uses up any of the yearly allowance. */
    public function countsTowardsAllowance(LeaveType $type): bool
    {
        return in_array($type->value, $this->allowanceTypeValues(), true);
    }

    /**
     * Working days between two dates (both included), skipping non-working
     * weekdays and public holidays.
     */
    public function workingDays(CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        $day = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        $count = 0;

        for (; $day->lte($end); $day->addDay()) {
            if ($this->isWorkingDay($day)) {
                $count++;
            }
        }

        return $count;
    }

    /** A day planned at work (WorkPlanning) that is not a public holiday. */
    public function isWorkingDay(CarbonInterface|string $day): bool
    {
        return app(WorkPlanning::class)->day(Carbon::parse($day), $this->userId, $this->siteId)->isWorkingDay();
    }

    /** Whether a leave type can start in the afternoon or end at noon. */
    public function allowsHalfDays(LeaveType $type): bool
    {
        return in_array($type->value, LeaveRules::get('half_day_types'), true);
    }

    /**
     * Days of leave between two dates, counting half a day for a leave that starts
     * in the afternoon or ends at noon. Optionally only the part between $from and
     * $to: a half day only counts when its day is inside that part.
     */
    public function leaveDays(
        CarbonInterface|string $start,
        CarbonInterface|string $end,
        bool $startHalf = false,
        bool $endHalf = false,
        CarbonInterface|string|null $from = null,
        CarbonInterface|string|null $to = null,
    ): float {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        $from = $from ? Carbon::parse($from)->startOfDay()->max($start) : $start->copy();
        $to = $to ? Carbon::parse($to)->startOfDay()->min($end) : $end->copy();

        if ($from->gt($to)) {
            return 0.0;
        }

        $days = (float) $this->workingDays($from, $to);

        if ($startHalf && $from->isSameDay($start) && $this->isWorkingDay($start)) {
            $days -= 0.5;
        }
        if ($endHalf && $to->isSameDay($end) && $this->isWorkingDay($end)) {
            $days -= 0.5;
        }

        return max(0.0, $days);
    }

    /**
     * Days a leave takes from the allowance, limited to one calendar year and up
     * to a date when given. Fully counted types use their (half) days; fixed
     * deductions (mariage, décès) count once, in the year the leave starts.
     */
    public function allowanceDays(
        LeaveType $type,
        CarbonInterface|string $start,
        CarbonInterface|string $end,
        ?int $year = null,
        bool $startHalf = false,
        bool $endHalf = false,
        CarbonInterface|string|null $until = null,
    ): float {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        $to = $year ? Carbon::create($year, 12, 31) : $end->copy();
        if ($until) {
            $to = $to->min(Carbon::parse($until)->startOfDay());
        }

        if (in_array($type->value, LeaveRules::get('counted_types'), true)) {
            return $this->leaveDays($start, $end, $startHalf, $endHalf, $year ? Carbon::create($year, 1, 1) : null, $to);
        }

        $deduction = LeaveRules::get('fixed_deductions')[$type->value] ?? null;

        if ($deduction === null || ($year && $start->year !== $year) || $start->gt($to)) {
            return 0.0;
        }

        return (float) min($deduction, $this->workingDays($start, $end->min($to)));
    }

    /** Allowance days a user's accepted requests use in a year up to a date (included). */
    public function usedDaysUntil(int $userId, int $year, CarbonInterface|string $date): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($userId)->usedDaysUntil(...func_get_args());
        }

        $date = Carbon::parse($date)->startOfDay();

        if ($date->lt(Carbon::create($year, 1, 1))) {
            return 0.0;
        }

        return $this->openingTaken($userId, $year) + (float) Demande::query()
            ->where('user_id', $userId)
            ->whereIn('etat', LeaveStatus::booked())
            ->whereIn('type_conge', $this->allowanceTypeValues())
            ->whereDate('date_debut', '<=', $date->copy()->min(Carbon::create($year, 12, 31)))
            ->whereDate('date_fin', '>=', Carbon::create($year, 1, 1))
            ->get()
            ->sum(fn (Demande $demande) => $this->allowanceDays(
                $demande->type_conge,
                $demande->date_debut,
                $demande->date_fin,
                $year,
                $demande->start_half,
                $demande->end_half,
                $date,
            ));
    }

    /** Allowance days a user's accepted requests use in a year. */
    public function usedDays(int $userId, int $year, ?int $excludeDemandeId = null): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($userId)->usedDays(...func_get_args());
        }

        return (float) $this->acceptedInYear($userId, $year, $excludeDemandeId)->sum('days');
    }

    /** Last day (end of 31 March by default) on which days carried into a year can be used. */
    public function carryOverExpiry(int $year): Carbon
    {
        return Carbon::parse($year.'-'.LeaveRules::get('carry_over_expiry'));
    }

    /**
     * Unused days of the previous year carried into this one. Only that year's own
     * days carry over (days it had itself carried in never roll again), and only
     * from the year the account was created in the app: earlier leave was not
     * recorded here.
     */
    public function carriedOver(User $user, int $year): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($user)->carriedOver(...func_get_args());
        }

        // A company that switched during the year gave the days left from the year before.
        if ($user->opening_year === $year) {
            return (float) $user->opening_carried_days;
        }

        $previous = $year - 1;

        if ($previous < ($user->created_at->year ?? now()->year)) {
            return 0.0;
        }

        $earned = $this->earnedDays($user, $previous, Carbon::create($previous, 12, 31));
        $usedOwnDays = $this->usedDays($user->id, $previous) - $this->carryUsed($user, $previous);

        return max(0.0, $earned - $usedOwnDays);
    }

    /**
     * Days a user can use in a year by a given date: earned so far, plus the days
     * carried in (all of them until they expire, then only those actually used).
     */
    public function availableDays(User $user, int $year, CarbonInterface|string $asOf): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($user)->availableDays(...func_get_args());
        }

        $carried = Carbon::parse($asOf)->lte($this->carryOverExpiry($year))
            ? $this->carriedOver($user, $year)
            : $this->carryUsed($user, $year);

        return $this->earnedDays($user, $year, $asOf) + $carried;
    }

    /**
     * Days available in a year so far (all of a past year, none of a future one)
     * minus the days its accepted requests use, planned ones included.
     */
    public function remainingDays(int $userId, int $year): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($userId)->remainingDays(...func_get_args());
        }

        return $this->availableDays(User::findOrFail($userId), $year, $this->asOf($year)) - $this->usedDays($userId, $year);
    }

    /**
     * The signed-in user's balance for the current year, as shown in the app.
     *
     * @return array<string, mixed>
     */
    public function balance(User $user): array
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($user)->balance(...func_get_args());
        }

        $year = now()->year;
        $expiry = $this->carryOverExpiry($year);
        $carried = $this->carriedOver($user, $year);
        $carryUsed = $this->carryUsed($user, $year);
        $used = $this->usedDays($user->id, $year);

        return [
            'annualDays' => $this->annualEntitlement($user, $year),
            'earnedDays' => $this->earnedDays($user, $year, now()),
            'usedDays' => $used,
            'remainingDays' => $this->availableDays($user, $year, now()) - $used,
            // Days brought from last year, and how many are still unused before they expire.
            'carriedDays' => $carried,
            'carryUsedDays' => $carryUsed,
            'carryLeftDays' => now()->lte($expiry) ? $carried - $carryUsed : 0.0,
            'carryExpires' => $expiry->toDateString(),
            // Part of usedDays taken before the company used the app.
            'openingTakenDays' => $user->opening_year === $year ? (float) $user->opening_taken_days : 0.0,
            'hireDate' => $user->hire_date?->toDateString(),
            'eligibleFrom' => $this->eligibleFrom($user)?->toDateString(),
        ];
    }

    /**
     * The balance() of many people: their requests are read once for all of them.
     *
     * @param  Collection<int, User>  $people  with all their columns
     * @return array<int, array<string, mixed>> By user id
     */
    public function balancesOf(Collection $people): array
    {
        $booked = $this->bookedRequests()->whereIn('user_id', $people->pluck('id'))->get()->groupBy('user_id');

        return $people->mapWithKeys(function (User $person) use ($booked) {
            $calculator = $this->forUser($person);
            [$calculator->person, $calculator->booked] = [$person, $booked[$person->id] ?? collect()];

            return [$person->id => $calculator->balance($person)];
        })->all();
    }

    /**
     * First calendar year in which accepting this leave would use days not yet
     * available, or null if it fits. Requests are taken in date order: each one
     * may only use what has been earned by the day it starts, after the earlier
     * ones, plus carried-over days for the part of the leave before they expire.
     */
    public function yearOverAllowance(
        int $userId,
        LeaveType $type,
        string $start,
        string $end,
        ?int $excludeDemandeId = null,
        bool $startHalf = false,
        bool $endHalf = false,
    ): ?int {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($userId)->yearOverAllowance(...func_get_args());
        }

        $user = User::findOrFail($userId);

        for ($year = Carbon::parse($start)->year; $year <= Carbon::parse($end)->year; $year++) {
            $requested = $this->allowanceDays($type, $start, $end, $year, $startHalf, $endHalf);

            if ($requested == 0) {
                continue;
            }

            $newStart = Carbon::parse($start)->max(Carbon::create($year, 1, 1));
            $carried = $this->carriedOver($user, $year);
            $requests = $this->acceptedInYear($userId, $year, $excludeDemandeId)
                ->push([
                    'start' => $newStart,
                    'days' => $requested,
                    'beforeExpiry' => $this->daysBeforeExpiry($type, $start, $end, $year, $startHalf, $endHalf),
                ])
                ->sortBy(fn (array $request) => $request['start']->timestamp);

            $cumulative = 0;
            $cumulativeBeforeExpiry = 0;
            foreach ($requests as $request) {
                $cumulative += $request['days'];
                $cumulativeBeforeExpiry += $request['beforeExpiry'];
                // Carried days only cover leave days up to their expiry date.
                $available = $this->earnedDays($user, $year, $request['start']) + min($carried, $cumulativeBeforeExpiry);

                // Requests before this one were already checked when accepted; days taken before the app are a given.
                if (! ($request['opening'] ?? false) && $request['start']->gte($newStart) && $cumulative > $available) {
                    return $year;
                }
            }
        }

        return null;
    }

    /**
     * A user's accepted requests that use allowance days in a year, with their
     * start in that year and the days they use there. Days taken before the
     * company used the app come first, dated 1 January: like any early leave,
     * they use the carried-in days first.
     *
     * @return Collection<int, array{start: Carbon, days: float, beforeExpiry: float, opening?: bool}>
     */
    private function acceptedInYear(int $userId, int $year, ?int $excludeDemandeId = null): Collection
    {
        if ($this->booked !== null && $excludeDemandeId === null) {
            return $this->accepted[$year] ??= $this->daysUsed($userId, $year, $this->booked->filter(
                fn (Demande $demande) => Carbon::parse($demande->date_debut)->year <= $year && Carbon::parse($demande->date_fin)->year >= $year
            ));
        }

        return $this->daysUsed($userId, $year, $this->bookedRequests()
            ->where('user_id', $userId)
            ->when($excludeDemandeId !== null, fn ($q) => $q->whereKeyNot($excludeDemandeId))
            ->whereDate('date_debut', '<=', Carbon::create($year, 12, 31))
            ->whereDate('date_fin', '>=', Carbon::create($year, 1, 1))
            ->get());
    }

    /** @return Builder<Demande> Requests that use allowance days. While HR has not decided on a cancellation, the leave keeps them. */
    private function bookedRequests(): Builder
    {
        return Demande::query()->whereIn('etat', LeaveStatus::booked())->whereIn('type_conge', $this->allowanceTypeValues());
    }

    /**
     * @param  Collection<int, Demande>  $requests  of that user, on that year
     * @return Collection<int, array{start: Carbon, days: float, beforeExpiry: float, opening?: bool}>
     */
    private function daysUsed(int $userId, int $year, Collection $requests): Collection
    {
        $taken = $this->openingTaken($userId, $year);
        $opening = $taken > 0
            ? [['start' => Carbon::parse("{$year}-01-01"), 'days' => $taken, 'beforeExpiry' => $taken, 'opening' => true]]
            : [];

        return collect($opening)->concat($requests
            ->map(fn (Demande $demande) => [
                'start' => Carbon::parse($demande->date_debut)->max(Carbon::create($year, 1, 1)),
                'days' => $this->allowanceDays(
                    $demande->type_conge, $demande->date_debut, $demande->date_fin, $year, $demande->start_half, $demande->end_half
                ),
                'beforeExpiry' => $this->daysBeforeExpiry(
                    $demande->type_conge, $demande->date_debut, $demande->date_fin, $year, $demande->start_half, $demande->end_half
                ),
            ]))
            ->values()
            ->toBase();
    }

    /** Days of a year's allowance taken before the company used the app (opening balance, 9.6). */
    private function openingTaken(int $userId, int $year): float
    {
        if ($this->person !== null) {
            return $this->person->opening_year === $year ? (float) $this->person->opening_taken_days : 0.0;
        }

        return (float) User::query()->whereKey($userId)->where('opening_year', $year)->value('opening_taken_days');
    }

    /** Allowance days a leave uses in a year up to the carry-over expiry date. */
    private function daysBeforeExpiry(
        LeaveType $type,
        CarbonInterface|string $start,
        CarbonInterface|string $end,
        int $year,
        bool $startHalf = false,
        bool $endHalf = false,
    ): float {
        return $this->allowanceDays($type, $start, $end, $year, $startHalf, $endHalf, $this->carryOverExpiry($year));
    }

    /** Carried-over days actually used in a year: leave days up to the expiry date, at most what was carried. */
    public function carryUsed(User $user, int $year): float
    {
        // Count the holidays of this employee's site.
        if (! $this->scoped) {
            return $this->forUser($user)->carryUsed(...func_get_args());
        }

        $carried = $this->carriedOver($user, $year);

        return $carried > 0
            ? min($carried, (float) $this->acceptedInYear($user->id, $year)->sum('beforeExpiry'))
            : 0.0;
    }

    /** The date a year's balance is read at: today, or the end/start of a past/future year. */
    private function asOf(int $year): Carbon
    {
        return match (true) {
            $year < now()->year => Carbon::create($year, 12, 31),
            $year > now()->year => Carbon::create($year, 1, 1)->subDay(),
            default => now(),
        };
    }

    /** @return list<string> */
    private function allowanceTypeValues(): array
    {
        return [...LeaveRules::get('counted_types'), ...array_keys(LeaveRules::get('fixed_deductions'))];
    }
}
