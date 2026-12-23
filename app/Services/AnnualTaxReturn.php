<?php

namespace App\Services;

use App\Enums\ContractType;
use App\Models\Departure;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A year of salaries for the income-tax return (état 9421, roadmap 7.4), added
 * up from the payslips of validated months only: nothing is recalculated, so
 * the return always says what the payslips said.
 *
 * One line per person, or two for someone who was a trainee part of the year
 * (trainees have their own list). Refunds of expenses are not income: left out.
 */
class AnnualTaxReturn
{
    /** Added up over the months, from the payslip's own figures. */
    private const SUMS = ['gross', 'exempt_allowances', 'professional_expenses', 'cnss', 'amo', 'deductible_benefits', 'taxable', 'family_deduction', 'ir', 'net'];

    /** @return Collection<int, Payslip> The year's payslips, of validated months, oldest first. */
    public function payslips(int $year, ?User $user = null): Collection
    {
        return Payslip::with(['run', 'user.profile', 'user.contracts'])
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->whereHas('run', fn ($query) => $query->where('status', 'locked')->whereYear('month', $year))
            ->get()
            ->sortBy(fn (Payslip $payslip) => $payslip->run->month)
            ->values();
    }

    /**
     * @param  Collection<int, Payslip>  $payslips
     * @return list<array<string, mixed>> One line per person and kind (permanent staff, trainees), by name.
     */
    public function lines(Collection $payslips): array
    {
        return $payslips
            ->groupBy(fn (Payslip $payslip) => $payslip->user_id.'-'.($this->isTrainee($payslip) ? 'trainee' : 'permanent'))
            ->map(fn (Collection $months, string $key) => $this->line($months->values(), str_ends_with($key, 'trainee')))
            ->sortBy(fn (array $line) => [mb_strtolower($line['last_name']), mb_strtolower($line['first_name'])])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Payslip>  $payslips
     * @return array<string, float> The IR withheld each month: "01" to "12".
     */
    public function withheldByMonth(Collection $payslips): array
    {
        $months = $payslips->groupBy(fn (Payslip $payslip) => $payslip->run->month->format('m'));

        return collect(range(1, 12))
            ->mapWithKeys(fn (int $month) => [
                $key = sprintf('%02d', $month) => round((float) ($months[$key] ?? collect())->sum(fn (Payslip $payslip) => $payslip->figures['ir']), 2),
            ])
            ->all();
    }

    /**
     * What to complete or check before filing.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{months: list<string>, people: list<array<string, mixed>>, departures: list<string>}
     */
    public function gaps(int $year, array $lines): array
    {
        // Months already over, without a validated payroll.
        $locked = PayrollRun::where('status', 'locked')->whereYear('month', $year)->get()->map(fn (PayrollRun $run) => $run->month->month)->all();
        $months = collect(range(1, 12))
            ->map(fn (int $month) => Carbon::create($year, $month))
            ->filter(fn (Carbon $month) => $month->copy()->endOfMonth()->isPast() && ! in_array($month->month, $locked, true))
            ->map(fn (Carbon $month) => $month->format('Y-m'));

        $people = collect($lines)
            ->map(fn (array $line) => ['user_id' => $line['user_id'], 'name' => $line['name'], 'missing' => array_keys(array_filter([
                'CIN' => blank($line['cin']),
                'N° CNSS' => blank($line['cnss_number']),
                'adresse' => blank($line['address']),
                'situation familiale' => blank($line['marital_status']),
            ]))])
            ->filter(fn (array $person) => $person['missing'] !== [])
            ->unique('user_id');

        // Settlements are paid outside the payslips: their taxable part is not in these figures.
        $departures = Departure::with('user:id,name')->whereNotNull('settlement_locked_at')->whereYear('last_day', $year)->get()
            ->map(fn (Departure $departure) => $departure->user?->name)->filter();

        return ['months' => $months->values()->all(), 'people' => $people->values()->all(), 'departures' => $departures->values()->all()];
    }

    /**
     * @param  Collection<int, Payslip>  $months
     * @return array<string, mixed>
     */
    private function line(Collection $months, bool $trainee): array
    {
        $latest = $months->last();
        $user = $latest->user;
        $frozen = $latest->figures['employee'];
        $sums = collect(self::SUMS)->mapWithKeys(fn (string $key) => [$key => round((float) $months->sum(fn (Payslip $p) => $p->figures[$key] ?? 0), 2)])->all();
        // CNSS, AMO and the deductible shares of retirement and health plans (7.8).
        $contributions = round($sums['cnss'] + $sums['amo'] + $sums['deductible_benefits'], 2);
        // One "name" field in the app: its first word is taken as the first name.
        $name = trim($frozen['name']);
        [$first, $last] = [...explode(' ', $name, 2), ''];

        return [
            'user_id' => $latest->user_id,
            'trainee' => $trainee,
            'name' => $name,
            'last_name' => $last ?: $first,
            'first_name' => $last ? $first : '',
            'matricule' => $frozen['matricule'] ?? null,
            // The file as it is today first: HR may have completed it since the payslip.
            'cin' => $user->profile?->cin ?: ($frozen['cin'] ?? null),
            'cnss_number' => $user->profile?->cnss_number ?: ($frozen['cnss_number'] ?? null),
            'address' => collect([$user->profile?->address, $user->profile?->city])->filter()->implode(', '),
            'marital_status' => $user->profile?->marital_status?->value,
            'months' => $months->count(),
            'days' => (int) $months->sum(fn (Payslip $p) => round($p->run->month->daysInMonth * ($p->figures['month_days'] > 0 ? $p->figures['employed_days'] / $p->figures['month_days'] : 0))),
            'paid' => round($sums['gross'] + $sums['exempt_allowances'], 2),
            'exempt' => $sums['exempt_allowances'],
            'gross' => $sums['gross'],
            'professional_expenses' => $sums['professional_expenses'],
            // "35", "25": the rate of the latest month.
            'expenses_rate' => (string) round($latest->figures['professional_expenses_rate'] * 100, 2),
            'contributions' => $contributions,
            'deductions' => round($sums['professional_expenses'] + $contributions, 2),
            'taxable' => $sums['taxable'],
            'dependents' => $latest->figures['dependents'],
            'family_deduction' => $sums['family_deduction'],
            'ir' => $sums['ir'],
            'net' => $sums['net'],
        ];
    }

    /** Whether that month was paid under an internship contract (the latest contract of the month counts). */
    private function isTrainee(Payslip $payslip): bool
    {
        $start = $payslip->run->month;
        $end = $start->copy()->endOfMonth();

        return $payslip->user->contracts
            ->filter(fn (EmploymentContract $contract) => $contract->start_date->lte($end) && ($contract->end_date === null || $contract->end_date->gte($start)))
            ->sortByDesc('start_date')
            ->first()?->type === ContractType::Internship;
    }
}
