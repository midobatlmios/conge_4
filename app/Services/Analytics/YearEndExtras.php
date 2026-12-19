<?php

namespace App\Services\Analytics;

use App\Models\User;

/**
 * The §10 figures added to the year-end report (roadmap 10.7), computed by
 * the same services as their pages, so the files show the same numbers.
 *
 * - Payroll cost per department, year on year: every year (« Recrutement et
 *   rémunération » for that year).
 * - Current year only, as on the pages: the balance forecast (« Indicateurs
 *   RH », with the report's department and site filters), and the current
 *   picture: team coverage, absence forecast, recruitment funnel, pay spread.
 * - The company-wide sections (payroll by department, coverage, absence
 *   forecast, funnel, pay spread) are left out of a report filtered by
 *   department or site: their pages cover the whole company.
 * - Coverage, absence forecast, funnel and pay spread are Admin and RH pages:
 *   left out for Paie, who can export the report too.
 */
class YearEndExtras
{
    public function __construct(
        private readonly BalanceForecast $balanceForecast,
        private readonly PayAnalytics $pay,
        private readonly TeamCoverage $coverage,
        private readonly AbsenceForecast $absenceForecast,
        private readonly RecruitmentFunnel $funnel,
    ) {}

    /**
     * Employees concerned by the year-end forecast, with the report's filters:
     * also what « Indicateurs RH » lists.
     *
     * @return list<array<string, mixed>>
     */
    public function balanceForecast(?int $departmentId, ?int $siteId): array
    {
        return $this->balanceForecast->concerned(
            User::active()->with(['department:id,name', 'contracts'])
                ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
                ->when($siteId, fn ($query) => $query->where('site_id', $siteId))
                ->orderBy('name')->get(),
        );
    }

    /** @return array<string, mixed> Each section, or null when it is not in this report. */
    public function compute(int $year, ?int $departmentId, ?int $siteId, User $viewer): array
    {
        $current = $year === now()->year;
        $companyWide = ! $departmentId && ! $siteId;
        $hr = $viewer->isHr();   // Admin or RH

        return [
            'payroll' => $companyWide ? $this->pay->payroll($year) : null,
            'balance_forecast' => $current ? $this->balanceForecast($departmentId, $siteId) : null,
            'coverage' => $current && $companyWide && $hr ? $this->coverage->heatmap() : null,
            'absence_forecast' => $current && $companyWide && $hr ? $this->absenceForecast->compute() : null,
            'funnel' => $current && $companyWide && $hr ? $this->funnel->compute() : null,
            'spread' => $current && $companyWide && $hr ? $this->pay->spread() : null,
        ];
    }
}
