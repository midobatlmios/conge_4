<?php

namespace App\Services\Analytics;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Demande;
use App\Models\User;
use App\Services\LeaveCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Absence forecast (roadmap 10.5): expected sick and planned leave days per
 * department for the current month and the next two, from the same months of
 * past years; and, for the last three months, the forecast next to what
 * happened, so its quality can be checked.
 *
 * Method (plain statistics, tested on fixed data):
 * - For a month, each past year (at most YEARS back, only months the app has
 *   data for: from the month of the first accepted leave) gives a rate:
 *   working days of accepted leave ÷ people in the group on the 15th.
 * - Expected = average rate × people in the group on the 15th of the target
 *   month; range = lowest and highest rate × the same people.
 * - Fewer than MIN_YEARS past years: no forecast ("pas assez d'historique").
 * - A past month's forecast only uses the years before it, so it is what the
 *   page would have shown at the time: nothing needs to be stored.
 * - Sick: sick leave. Planned: annual leave, recovery and family events
 *   (unpaid leave is in neither, as on « Indicateurs RH »). Accepted leave only.
 * - Groups: current departments; those under 5 active people merged into
 *   « Autres » (as on the coverage heatmap); plus the whole company.
 */
class AbsenceForecast
{
    public const YEARS = 5;

    public const MIN_YEARS = 2;

    public const KINDS = ['sick', 'planned'];

    public function __construct(private readonly LeaveCalculator $calculator) {}

    /** @return array<string, mixed> */
    public function compute(): array
    {
        $current = today()->startOfMonth();
        $months = collect(range(-3, 2))->map(fn (int $offset) => $current->copy()->addMonthsNoOverflow($offset));

        $people = User::query()->with('department:id,name')->get();
        $leaves = Demande::query()
            ->whereIn('etat', LeaveStatus::booked())
            ->whereNotIn('type_conge', [LeaveType::Unpaid])
            ->get();
        $firstLeave = $leaves->min('date_debut');
        $dataFrom = $firstLeave ? Carbon::parse($firstLeave)->startOfMonth() : null;

        // Days per user, month (Y-m) and kind, computed once.
        $days = [];
        foreach ($leaves as $leave) {
            $kind = $leave->type_conge === LeaveType::Sick ? 'sick' : 'planned';
            $calendar = $this->calculator->forUser($leave->user_id);
            $start = Carbon::parse($leave->date_debut)->startOfDay();
            $end = Carbon::parse($leave->date_fin)->startOfDay();
            for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonthNoOverflow()) {
                $value = $calendar->leaveDays($start, $end, (bool) $leave->start_half, (bool) $leave->end_half, $month, $month->copy()->endOfMonth());
                $days[$leave->user_id][$month->format('Y-m')][$kind] = ($days[$leave->user_id][$month->format('Y-m')][$kind] ?? 0) + $value;
            }
        }

        $groups = $this->groups($people);

        return [
            'months' => $months->map(fn (Carbon $month) => [
                'month' => $month->format('Y-m'),
                'past' => $month->lt($current),
                'current' => $month->eq($current),
            ])->all(),
            'min_years' => self::MIN_YEARS,
            'groups' => $groups->map(fn (array $group) => [
                'name' => $group['name'],
                'total' => $group['total'],
                'months' => $months->map(fn (Carbon $month) => $this->month($group['members'], $month, $current, $dataFrom, $days))->all(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> One group and month: per kind, the forecast and, once over, what happened. */
    private function month(Collection $members, Carbon $month, Carbon $current, ?Carbon $dataFrom, array $days): array
    {
        $key = $month->format('Y-m');
        $people = $this->peopleOn($members, $month);
        $result = ['people' => $people->count()];

        // Past years' rates for the same month, from the data the app has.
        $rates = [];
        for ($year = $month->year - 1; $year >= $month->year - self::YEARS; $year--) {
            $past = Carbon::create($year, $month->month, 1);
            if ($dataFrom === null || $past->lt($dataFrom)) {
                break;
            }
            $then = $this->peopleOn($members, $past);
            if ($then->isEmpty()) {
                continue;
            }
            foreach (self::KINDS as $kind) {
                $rates[$kind][$year] = $this->sum($then, $past->format('Y-m'), $kind, $days) / $then->count();
            }
        }

        foreach (self::KINDS as $kind) {
            $kindRates = $rates[$kind] ?? [];
            $enough = count($kindRates) >= self::MIN_YEARS;
            $result[$kind] = [
                'years' => count($kindRates),
                'expected' => $enough ? round(array_sum($kindRates) / count($kindRates) * $people->count(), 1) : null,
                'low' => $enough ? round(min($kindRates) * $people->count(), 1) : null,
                'high' => $enough ? round(max($kindRates) * $people->count(), 1) : null,
                // What happened (past months), or what is already accepted (this month and later).
                'actual' => $month->lt($current) ? $this->sum($people, $key, $kind, $days) : null,
                'booked' => $month->gte($current) ? $this->sum($people, $key, $kind, $days) : null,
            ];
        }

        return $result;
    }

    /** People in the group on the 15th of the month: hired by then, not yet gone. */
    private function peopleOn(Collection $members, Carbon $month): Collection
    {
        $day = $month->copy()->day(15);

        return $members->filter(fn (User $user) => (! $user->hire_date || $user->hire_date->lte($day))
            && (! $user->deactivated_at || $user->deactivated_at->copy()->startOfDay()->gt($day)));
    }

    private function sum(Collection $people, string $month, string $kind, array $days): float
    {
        return (float) $people->sum(fn (User $user) => $days[$user->id][$month][$kind] ?? 0);
    }

    /**
     * Current departments (with the people who have left them); those under
     * TeamCoverage::MIN_GROUP active people go into « Autres »; then the whole company.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, array{name: string, total: bool, members: Collection<int, User>}>
     */
    private function groups(Collection $people): Collection
    {
        $byDepartment = $people->groupBy(fn (User $user) => $user->department_id ?? 0);
        $small = $byDepartment->filter(fn (Collection $members) => $members->whereNull('deactivated_at')->count() < TeamCoverage::MIN_GROUP);

        $groups = $byDepartment->diffKeys($small)
            ->map(fn (Collection $members) => ['name' => $members->first()->department->name ?? 'Sans département', 'total' => false, 'members' => $members])
            ->sortBy('name')
            ->values();
        if ($small->isNotEmpty()) {
            $groups->push(['name' => 'Autres', 'total' => false, 'members' => $people->filter(fn (User $user) => $small->has($user->department_id ?? 0))->values()]);
        }
        $groups->push(['name' => 'Toute l’entreprise', 'total' => true, 'members' => $people]);

        return $groups;
    }
}
