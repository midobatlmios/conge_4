<?php

namespace App\Services;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The platform dashboard's figures (8.31), built from the same counts as the
 * companies list (active employees = accounts not deactivated) so the two
 * always agree. Counts and amounts only, never personal data.
 */
class PlatformStats
{
    /** No one used the space for this many days (or ever): "à risque". */
    public const INACTIVE_AFTER_DAYS = 14;

    /**
     * A company with no activity since INACTIVE_AFTER_DAYS (or none at all).
     *
     * @param  Builder<Company>  $query
     * @return Builder<Company>
     */
    public static function whereInactive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNull('last_active_at')
            ->orWhere('last_active_at', '<', now()->subDays(self::INACTIVE_AFTER_DAYS)));
    }

    /**
     * @return array{
     *     companies: array{total: int, active: int, suspended: int},
     *     employees: array{total: int, billable: int},
     *     revenue: array{total: int, monthly: array{companies: int, employees: int, amount: int, price: int}, yearly: array{companies: int, employees: int, amount: int, price: int}},
     *     signups: list<array{month: string, count: int}>,
     *     at_risk: array{count: int, companies: list<array{id: int, name: string, slug: string, active_employees: int, last_active_at: string|null}>}
     * }
     */
    public function all(): array
    {
        /** @var Collection<int, Company> $companies */
        // Closed accounts (8.36) are gone, the public demo (9.5) is not a customer:
        // only the companies list shows them, on request.
        $companies = Company::query()->whereNotIn('status', [Company::CLOSED, Company::DEMO])
            ->withCount(['users as active_employees_count' => fn ($query) => $query->whereNull('deactivated_at')])
            ->get();

        $active = $companies->where('status', Company::ACTIVE);

        return [
            'companies' => [
                'total' => $companies->count(),
                'active' => $active->count(),
                'suspended' => $companies->where('status', Company::SUSPENDED)->count(),
            ],
            'employees' => [
                'total' => (int) $companies->sum('active_employees_count'),
                // Suspended companies are not billed.
                'billable' => (int) $active->sum('active_employees_count'),
            ],
            'revenue' => $this->revenue($active),
            'signups' => $this->signups(),
            'at_risk' => $this->atRisk(),
        ];
    }

    /**
     * Estimated monthly revenue of the active companies: active employees ×
     * the price of their cycle (yearly companies as a monthly equivalent).
     *
     * @param  Collection<int, Company>  $active
     */
    private function revenue(Collection $active): array
    {
        $prices = Subscription::prices();
        $cycle = function (string $cycle) use ($active, $prices) {
            $companies = $active->where('billing_cycle', $cycle);
            $employees = (int) $companies->sum('active_employees_count');

            return ['companies' => $companies->count(), 'employees' => $employees, 'amount' => $employees * $prices[$cycle], 'price' => $prices[$cycle]];
        };

        $monthly = $cycle(Company::MONTHLY);
        $yearly = $cycle(Company::YEARLY);

        return ['total' => $monthly['amount'] + $yearly['amount'], 'monthly' => $monthly, 'yearly' => $yearly];
    }

    /** @return list<array{month: string, count: int}> New companies per month, the last 12 months, oldest first. */
    private function signups(int $months = 12): array
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $dates = Company::query()->where('status', '!=', Company::DEMO)->where('created_at', '>=', $first)->pluck('created_at');

        return collect(range(0, $months - 1))->map(function (int $i) use ($first, $dates) {
            $month = $first->addMonths($i);

            return ['month' => $month->format('Y-m'), 'count' => $dates->filter(fn ($at) => $at->format('Y-m') === $month->format('Y-m'))->count()];
        })->all();
    }

    /** Active companies nobody used for INACTIVE_AFTER_DAYS: the 10 quiet the longest, and how many in all. */
    private function atRisk(): array
    {
        $query = fn () => self::whereInactive(Company::query()->where('status', Company::ACTIVE));

        return [
            'count' => $query()->count(),
            'companies' => $query()
                ->withCount(['users as active_employees_count' => fn ($q) => $q->whereNull('deactivated_at')])
                ->orderByRaw('last_active_at is not null')
                ->orderBy('last_active_at')
                ->orderBy('name')
                ->limit(10)
                ->get()
                ->map(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'active_employees' => $company->active_employees_count,
                    'last_active_at' => $company->last_active_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
