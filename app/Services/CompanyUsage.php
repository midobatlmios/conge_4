<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Demande;
use App\Models\Payslip;
use App\Models\Review;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * How much a company uses each module (8.30), for the platform: counts per
 * month and sign-in figures, never who did what. Read from outside the
 * company, so the company filter is lifted and company_id does the filtering.
 */
class CompanyUsage
{
    /** @var array<string, array{0: class-string<Model>, 1: string}> Label => model and the date it is counted by. */
    public const MODULES = [
        'Demandes de congé' => [Demande::class, 'created_at'],
        'Pointages' => [AttendanceRecord::class, 'date'],
        'Bulletins de paie' => [Payslip::class, 'created_at'],
        'Évaluations' => [Review::class, 'created_at'],
        'Candidatures' => [Candidate::class, 'created_at'],
    ];

    /** Signed in within this many days counts as an active user. */
    public const ACTIVE_USER_DAYS = 30;

    /**
     * The last $months months, oldest first, with each module's count.
     *
     * @return array{months: list<string>, modules: list<array{label: string, counts: list<int>, total: int}>}
     */
    public function perMonth(Company $company, int $months = 6): array
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $periods = collect(range(0, $months - 1))->map(fn (int $i) => $first->addMonths($i));

        $modules = collect(self::MODULES)->map(function (array $module, string $label) use ($company, $periods) {
            [$class, $column] = $module;
            $counts = $periods->map(fn (CarbonImmutable $month) => $class::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company->id)
                ->whereBetween($column, [$month, $month->endOfMonth()])
                ->count())->all();

            return ['label' => $label, 'counts' => $counts, 'total' => array_sum($counts)];
        })->values()->all();

        return ['months' => $periods->map(fn (CarbonImmutable $month) => $month->format('Y-m'))->all(), 'modules' => $modules];
    }

    /** @return array{accounts: int, active_employees: int, signed_in_recently: int, last_login_at: string|null} */
    public function users(Company $company): array
    {
        $users = fn () => $company->users();

        return [
            'accounts' => $users()->count(),
            'active_employees' => $users()->whereNull('deactivated_at')->count(),
            'signed_in_recently' => $users()->where('last_login_at', '>=', now()->subDays(self::ACTIVE_USER_DAYS))->count(),
            'last_login_at' => ($last = $users()->max('last_login_at')) ? CarbonImmutable::parse($last)->toIso8601String() : null,
        ];
    }
}
