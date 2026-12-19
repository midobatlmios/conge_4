<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pay figures (roadmap 10.6).
 *
 * - Payroll cost per department, year on year: the same definition as
 *   « Indicateurs RH » (monthly gross salary of everyone employed on each
 *   month's last day, today for the current month), summed over the same
 *   months of both years: January to the current month for this year, the
 *   whole year otherwise. People are counted in their current department.
 * - Pay spread per job title: monthly gross salary today of active employees,
 *   median and quartiles. Job titles with fewer than MIN_GROUP people are not
 *   shown, so no one's salary can be read from the page; their people are
 *   grouped by staff category instead (cadre, employé, ouvrier: the contract
 *   in force), again only groups of MIN_GROUP or more. Each person is in one
 *   group at most, so no group can be worked out from the others.
 */
class PayAnalytics
{
    public const MIN_GROUP = 5;

    /** @return array<string, mixed> */
    public function payroll(int $year): array
    {
        $months = $year === now()->year ? now()->month : 12;
        $people = User::with(['department:id,name', 'contracts', 'careerChanges'])->get();

        $rows = $people->groupBy(fn (User $user) => $user->department?->name ?? '')
            ->map(function (Collection $members, string $name) use ($year, $months) {
                $current = $this->cost($members, $year, $months);
                $previous = $this->cost($members, $year - 1, $months);

                return ['name' => $name ?: null, ...$this->compare($current, $previous)];
            })
            ->sortBy(fn (array $row) => [$row['name'] === null, $row['name']])
            ->values();

        return [
            'year' => $year,
            'months' => $months,
            'departments' => $rows->all(),
            'total' => $this->compare($rows->sum('current'), $rows->sum('previous')),
        ];
    }

    /** @return array<string, mixed> */
    public function spread(): array
    {
        $today = today();
        $salaries = User::active()->with(['contracts', 'careerChanges'])->get()
            ->filter(fn (User $user) => ! $user->hire_date || $user->hire_date->lte($today))
            ->map(fn (User $user) => [
                'title' => trim((string) $user->job_title),
                'category' => $user->contractOn($today)?->category,
                'salary' => $user->salaryOn($today),
            ])
            ->filter(fn (array $row) => $row['salary'] !== null);

        // No job title: straight to the category fallback.
        $groups = $salaries->filter(fn (array $row) => $row['title'] !== '')->groupBy(fn (array $row) => mb_strtolower($row['title']));
        [$shown, $small] = $groups->partition(fn (Collection $rows) => $rows->count() >= self::MIN_GROUP);

        $rest = $small->flatten(1)->merge($salaries->filter(fn (array $row) => $row['title'] === ''));
        [$categories, $hidden] = $rest->filter(fn (array $row) => $row['category'] !== null)
            ->groupBy(fn (array $row) => $row['category']->value)
            ->partition(fn (Collection $rows) => $rows->count() >= self::MIN_GROUP);
        $hiddenPeople = $rest->count() - $categories->sum(fn (Collection $rows) => $rows->count());

        return [
            'min_group' => self::MIN_GROUP,
            'titles' => $shown->map(fn (Collection $rows) => ['title' => $rows->first()['title'], ...$this->quartiles($rows)])
                ->sortByDesc('median')->values()->all(),
            // People of the hidden job titles (or with none), by staff category.
            'categories' => $categories->map(fn (Collection $rows) => ['category' => $rows->first()['category']->label(), ...$this->quartiles($rows)])
                ->sortByDesc('median')->values()->all(),
            'hidden_titles' => $small->count(),
            'hidden_people' => $hiddenPeople,
        ];
    }

    /** @return array{people: int, q1: float, median: float, q3: float} */
    private function quartiles(Collection $rows): array
    {
        $values = $rows->pluck('salary');

        return [
            'people' => $rows->count(),
            'q1' => round(Stats::quantile($values, 0.25)),
            'median' => round(Stats::quantile($values, 0.5)),
            'q3' => round(Stats::quantile($values, 0.75)),
        ];
    }

    /** Payroll cost of these people over January to $months of a year. */
    private function cost(Collection $members, int $year, int $months): float
    {
        $total = 0.0;
        for ($month = 1; $month <= $months; $month++) {
            $day = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay()->min(today());
            foreach ($members as $user) {
                $employed = (! $user->hire_date || $user->hire_date->lte($day))
                    && (! $user->deactivated_at || $user->deactivated_at->copy()->startOfDay()->gt($day));
                if ($employed) {
                    $total += $user->salaryOn($day) ?? 0;
                }
            }
        }

        return round($total, 2);
    }

    /** @return array{current: float, previous: float, change: ?float} */
    private function compare(float $current, float $previous): array
    {
        return [
            'current' => round($current, 2),
            'previous' => round($previous, 2),
            'change' => $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null,
        ];
    }
}
