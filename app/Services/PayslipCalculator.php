<?php

namespace App\Services;

use App\Enums\BenefitBase;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\LoanKind;
use App\Enums\MaritalStatus;
use App\Enums\StaffCategory;
use App\Models\BenefitMembership;
use App\Models\Demande;
use App\Models\DisciplinaryCase;
use App\Models\Loan;
use App\Models\User;
use App\Support\PayrollRates;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Moroccan payslip for one employee and month, with the rates of that month's
 * year (PayrollRates: config/payroll.php and the company's own changes):
 *
 *   base salary (prorated to the working days employed that month)
 * − unpaid leave, suspension and unjustified absences (one day = monthly salary ÷ 26)
 * + seniority bonus (rate by completed years since the hire date, on that base)
 * + overtime (hourly rate = monthly salary ÷ 191 h, × 1.25 / 1.5 / 2; none
 *   pre-filled for cadres)
 * + taxable bonuses entered by Paie
 * = gross
 * − CNSS 4.48 % (gross capped at 6 000) − AMO 2.26 %
 * − retirement and health insurance plans (7.8): the employee's shares
 * − IR: (gross − frais professionnels − CNSS − AMO − deductible plans) through the
 *   monthly barème, minus the family deduction (spouse if married + children, max 6)
 * + allowances that are not taxable (transport, panier… within legal caps)
 * + approved expense reports (7.3: money paid back, neither gross nor payroll cost)
 * − advances Paie typed, then registered advances and loan instalments (7.9), as far
 *   as the salary allows: loans take a tenth of it at most (art. 386)
 * = net to pay
 *
 * Employer contributions, plans included, are computed too (payroll cost).
 */
class PayslipCalculator
{
    public function __construct(
        private readonly LeaveCalculator $leaves,
        private readonly AttendanceCalculator $attendance,
    ) {}

    /**
     * What the payslip is computed from, read from the employee's file and
     * attendance. Null when there is no salary to pay that month.
     *
     * @return array<string, mixed>|null
     */
    public function inputs(User $user, CarbonInterface $month): ?array
    {
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();
        [$first, $last] = $this->employedDays($user, $start, $end);

        if ($first->gt($last)) {
            return null;
        }

        $salary = $user->salaryOn($last);
        if ($salary === null || $salary <= 0) {
            return null;
        }

        $leaves = $this->leaves->forUser($user);
        $monthDays = $leaves->workingDays($start, $end);
        $employedDays = $leaves->workingDays($first, $last);
        if ($monthDays === 0) {
            // A planning (7.10) with no day of work this month: the salary is still due, by calendar days.
            [$monthDays, $employedDays] = [$start->daysInMonth, (int) $first->diffInDays($last) + 1];
        }
        [$overtime, $holidayHours] = $this->clockedHours($user, $start, $last);
        // Cadres are not paid overtime from clocking (Paie may still enter hours).
        if ($user->currentContract()?->category === StaffCategory::Executive) {
            $overtime = ['25' => 0.0, '50' => 0.0, '100' => 0.0];
        }
        // A disciplinary suspension (7.5) is unpaid too; attendance would also count those days as absent.
        $suspended = array_values(array_filter(DisciplinaryCase::suspendedDates($user, $first, $last), fn (string $day) => $leaves->isWorkingDay(Carbon::parse($day))));
        $unpaidLeave = $this->unpaidDays($user, $first, $last);
        $unpaid = $unpaidLeave + count($suspended);
        $absent = $this->absentDays($user, $first, $last, $suspended);
        $profile = $user->profile;
        $dependents = ($profile?->marital_status === MaritalStatus::Married ? 1 : 0) + (int) ($profile?->children_count ?? 0);

        return [
            'base_salary' => $salary,
            'month_days' => $monthDays,
            'employed_days' => min($employedDays, $monthDays),
            'hire_date' => $user->hire_date?->toDateString(),
            'dependents' => min($dependents, (int) PayrollRates::get('family_deduction_max_persons', $start->year)),
            'overtime_hours' => $overtime,
            'overtime_from_attendance' => $overtime,
            // Worked on public holidays the planning (7.10) includes.
            'holiday_hours' => $holidayHours,
            'holiday_from_attendance' => $holidayHours,
            'unpaid_days' => $unpaid,
            'unpaid_from_leave' => $unpaidLeave,
            // Other unpaid days HR decided: Paie sees how many, not why.
            'unpaid_from_hr' => count($suspended),
            'absent_days' => $absent,
            'absent_from_attendance' => $absent,
            // Which of the values above Paie changed by hand (kept on "Recalculer").
            'adjusted' => ['overtime' => false, 'holiday' => false, 'unpaid' => false, 'absent' => false],
            'bonuses' => [],
            'advances' => [],
            // Approved expense reports paid back this month: [report_id, label, amount] (PayrollRunController).
            'reimbursements' => [],
            'benefits' => $this->benefits($user, $start),
            // Registered loans and advances due this month (LoanSchedule, PayrollRunController).
            'loans' => [],
        ];
    }

    /**
     * The retirement and health plans that cover the employee that month (7.8).
     *
     * @return list<array<string, mixed>>
     */
    public function benefits(User $user, CarbonInterface $month): array
    {
        $start = Carbon::parse($month)->startOfMonth();
        [$first, $last] = $this->employedDays($user, $start, $start->copy()->endOfMonth()->startOfDay());

        return $user->loadMissing('benefitMemberships.plan')->benefitMemberships
            ->filter(fn (BenefitMembership $membership) => $membership->covers($first, $last))
            // Retirement first; two memberships of the same plan in the month count once.
            ->sortBy(fn (BenefitMembership $membership) => [$membership->plan->kind->value, $membership->plan->name])
            ->unique('benefit_plan_id')
            ->map(fn (BenefitMembership $membership) => $membership->plan->line($membership->member_number))
            ->values()->all();
    }

    /**
     * The net salary of an ordinary month (no absence, overtime, bonus or
     * advance): what a loan's monthly deduction is compared to. Null without a salary.
     */
    public function ordinaryNet(User $user): ?float
    {
        $month = today()->startOfMonth();
        $inputs = $this->inputs($user, $month);
        if ($inputs === null) {
            return null;
        }
        $figures = $this->compute([...$inputs, 'employed_days' => $inputs['month_days'], 'overtime_hours' => [], 'holiday_hours' => 0, 'unpaid_days' => 0, 'absent_days' => 0], $month);

        return round($figures['gross'] - $figures['deductions'], 2);
    }

    /**
     * Every line of the payslip.
     *
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    public function compute(array $inputs, CarbonInterface $month): array
    {
        $end = Carbon::parse($month)->endOfMonth()->startOfDay();
        $c = app(PayrollRates::class)->forYear($end->year);
        $round = fn (float $value) => round($value, 2);

        $ratio = $inputs['month_days'] > 0 ? $inputs['employed_days'] / $inputs['month_days'] : 0;
        $prorated = $round($inputs['base_salary'] * $ratio);

        // Unpaid leave and unjustified absences: one day = monthly salary ÷ 26.
        $dayValue = $inputs['base_salary'] / $c['days_per_month'];
        $unpaidDays = (float) ($inputs['unpaid_days'] ?? 0);
        $absentDays = (float) ($inputs['absent_days'] ?? 0);
        $absenceDeduction = $round(min($prorated, ($unpaidDays + $absentDays) * $dayValue));
        $base = $round($prorated - $absenceDeduction);

        // Paie's lines: taxable ones join the gross; others are paid on top of the net.
        $bonusLines = array_values(array_map(fn (array $line) => ['label' => $line['label'], 'amount' => $round((float) $line['amount']), 'taxable' => (bool) $line['taxable']], $inputs['bonuses'] ?? []));
        $taxableBonuses = $round(array_sum(array_column(array_filter($bonusLines, fn ($l) => $l['taxable']), 'amount')));
        $exemptAllowances = $round(array_sum(array_column(array_filter($bonusLines, fn ($l) => ! $l['taxable']), 'amount')));
        $advanceLines = array_values(array_map(fn (array $line) => ['label' => $line['label'], 'amount' => $round((float) $line['amount'])], $inputs['advances'] ?? []));
        $typedAdvances = $round(array_sum(array_column($advanceLines, 'amount')));
        $reimbursementLines = array_values(array_map(fn (array $line) => ['label' => $line['label'], 'amount' => $round((float) $line['amount'])], $inputs['reimbursements'] ?? []));
        $reimbursements = $round(array_sum(array_column($reimbursementLines, 'amount')));

        $years = $inputs['hire_date'] ? (int) Carbon::parse($inputs['hire_date'])->diffInYears($end) : 0;
        $seniorityRate = 0.0;
        foreach ($c['seniority'] as $minYears => $rate) {
            if ($years >= $minYears) {
                $seniorityRate = $rate;
                break;
            }
        }
        $seniority = $round($base * $seniorityRate);

        $hourly = $inputs['base_salary'] / $c['monthly_hours'];
        $overtimeLines = [];
        foreach ($c['overtime_rates'] as $key => $multiplier) {
            $hours = (float) ($inputs['overtime_hours'][$key] ?? 0);
            if ($hours > 0) {
                $overtimeLines[] = ['label' => "Heures supplémentaires +{$key} %", 'hours' => $hours, 'rate' => $round($hourly * $multiplier), 'amount' => $round($hours * $hourly * $multiplier)];
            }
        }
        $overtime = $round(array_sum(array_column($overtimeLines, 'amount')));
        $holidayHours = (float) ($inputs['holiday_hours'] ?? 0);
        $holidayWork = $round($holidayHours * $hourly * $c['holiday_work_rate']);

        $gross = $round($base + $seniority + $overtime + $holidayWork + $taxableBonuses);
        $cnss = $round(min($gross, $c['cnss_ceiling']) * $c['cnss_employee_rate']);
        $amo = $round($gross * $c['amo_employee_rate']);

        [$benefitLines, $employerBenefits] = $this->benefitLines($inputs['benefits'] ?? [], $gross, (float) $c['cnss_ceiling'], $round($gross - $cnss - $amo));
        $benefits = $round(array_sum(array_column($benefitLines, 'amount')));
        $deductibleBenefits = $round(array_sum(array_column(array_filter($benefitLines, fn ($l) => $l['deductible']), 'amount')));

        $pe = $c['professional_expenses'];
        $expensesRate = $gross <= $pe['threshold_monthly'] ? $pe['low_rate'] : $pe['high_rate'];
        $expenses = $round(min($gross * $expensesRate, $pe['cap_monthly']));
        $taxable = max(0, $round($gross - $expenses - $cnss - $amo - $deductibleBenefits));

        $irGross = 0.0;
        $irRate = 0.0;
        foreach ($c['ir_brackets'] as [$upTo, $rate, $deduction]) {
            if ($taxable <= $upTo) {
                $irGross = max(0, $taxable * $rate - $deduction);
                $irRate = $rate;
                break;
            }
        }
        $familyDeduction = $round($inputs['dependents'] * $c['family_deduction_per_person']);
        $ir = $round(max(0, $irGross - $familyDeduction));

        // Net pay: after contributions and tax, plus exempt allowances and expenses paid back, minus advances.
        $deductions = $round($cnss + $amo + $benefits + $ir);
        $netBeforeAdvances = $round($gross - $deductions + $exemptAllowances + $reimbursements);
        $loanLines = $this->loanLines($inputs['loans'] ?? [], $round($gross - $deductions), $round($gross - $deductions + $exemptAllowances - $typedAdvances));
        $advances = $round($typedAdvances + array_sum(array_column($loanLines, 'amount')));
        $net = $round($netBeforeAdvances - $advances);
        // CNSS declared days: 26 for a full month, minus unpaid and absent days.
        $cnssDays = max(0, (int) round($c['days_per_month'] * $ratio - $unpaidDays - $absentDays));

        $employer = [];
        foreach ($c['employer'] as $key => $line) {
            $employer[$key] = ['label' => $line['label'], 'rate' => $line['rate'], 'amount' => $round(($line['capped'] ? min($gross, $c['cnss_ceiling']) : $gross) * $line['rate'])];
        }
        $employer += $employerBenefits;
        $employerTotal = $round(array_sum(array_column($employer, 'amount')));

        return [
            'base_salary' => $inputs['base_salary'],
            'employed_days' => $inputs['employed_days'],
            'month_days' => $inputs['month_days'],
            'prorated' => $prorated,
            'day_value' => $round($dayValue),
            'unpaid_days' => $unpaidDays,
            'absent_days' => $absentDays,
            'absence_deduction' => $absenceDeduction,
            'base' => $base,
            'bonus_lines' => $bonusLines,
            'taxable_bonuses' => $taxableBonuses,
            'exempt_allowances' => $exemptAllowances,
            'advance_lines' => $advanceLines,
            'loan_lines' => $loanLines,
            'advances' => $advances,
            'reimbursement_lines' => $reimbursementLines,
            'reimbursements' => $reimbursements,
            'net_before_advances' => $netBeforeAdvances,
            'cnss_days' => $cnssDays,
            'seniority_years' => $years,
            'seniority_rate' => $seniorityRate,
            'seniority' => $seniority,
            'hourly_rate' => $round($hourly),
            'overtime_lines' => $overtimeLines,
            'overtime' => $overtime,
            'holiday_hours' => $holidayHours,
            'holiday_rate' => $round($hourly * $c['holiday_work_rate']),
            'holiday_work' => $holidayWork,
            'gross' => $gross,
            'cnss' => $cnss,
            'cnss_base' => $round(min($gross, $c['cnss_ceiling'])),
            'amo' => $amo,
            'benefit_lines' => $benefitLines,
            'benefits' => $benefits,
            'deductible_benefits' => $deductibleBenefits,
            'professional_expenses_rate' => $expensesRate,
            'professional_expenses' => $expenses,
            'taxable' => $taxable,
            'ir_rate' => $irRate,
            'dependents' => $inputs['dependents'],
            'family_deduction' => $familyDeduction,
            'ir' => $ir,
            'deductions' => $deductions,
            'net' => $net,
            'employer' => $employer,
            'employer_total' => $employerTotal,
            'employer_benefits' => $round(array_sum(array_column($employerBenefits, 'amount'))),
            'cost' => $round($gross + $employerTotal + $exemptAllowances),
        ];
    }

    /**
     * The retirement and health plans on a payslip: the employee's lines, and
     * the employer's to add to its contributions. The employee's shares stop
     * at what is left of the salary (a fixed amount in a month hardly worked).
     *
     * @param  list<array<string, mixed>>  $plans
     * @return array{0: list<array<string, mixed>>, 1: array<string, array{label: string, rate: float|null, amount: float}>}
     */
    private function benefitLines(array $plans, float $gross, float $ceiling, float $left): array
    {
        $lines = [];
        $employer = [];
        foreach ($plans as $plan) {
            $base = BenefitBase::from($plan['base'])->of($gross, $ceiling);
            $share = fn (float $share) => round($base === null ? $share : $base * $share / 100, 2);
            $rate = fn (float $share) => $base === null ? null : round($share / 100, 6);

            $due = $share($plan['employee_share']);
            $amount = round(max(0, min($due, $left)), 2);
            $left -= $amount;
            $lines[] = [
                'kind' => $plan['kind'], 'label' => $plan['label'], 'number' => $plan['number'] ?? null, 'deductible' => (bool) $plan['deductible'],
                'base' => $base, 'rate' => $rate($plan['employee_share']), 'due' => $due, 'amount' => $amount,
            ];
            if ($plan['employer_share'] > 0) {
                $employer["benefit_{$plan['plan_id']}"] = ['label' => $plan['label'], 'rate' => $rate($plan['employer_share']), 'amount' => $share($plan['employer_share'])];
            }
        }

        return [$lines, $employer];
    }

    /**
     * What is really deducted for registered loans and advances: an advance as
     * far as there is something left to pay, loans a tenth of the salary at most,
     * all together. The rest stays due for the next months.
     *
     * @param  list<array<string, mixed>>  $loans
     * @param  float  $salary  Net salary, without allowances and refunds
     * @param  float  $left  What is left to pay, refunds of expenses aside
     * @return list<array<string, mixed>>
     */
    private function loanLines(array $loans, float $salary, float $left): array
    {
        $loanCap = max(0, floor(round($salary * Loan::MAX_SHARE * 100, 4)) / 100);
        $lines = [];
        foreach ($loans as $loan) {
            $isLoan = $loan['kind'] === LoanKind::Loan->value;
            $amount = round(max(0, min($loan['amount'], $left, $isLoan ? $loanCap : INF)), 2);
            $left -= $amount;
            $loanCap -= $isLoan ? $amount : 0;
            $lines[] = [
                'loan_id' => $loan['loan_id'], 'kind' => $loan['kind'], 'label' => $loan['label'],
                'wanted' => round((float) $loan['amount'], 2), 'amount' => $amount, 'remaining' => round($loan['balance'] - $amount, 2),
            ];
        }

        return $lines;
    }

    /** @return array{0: Carbon, 1: Carbon} First and last day employed in a month (first after last: not employed). */
    private function employedDays(User $user, Carbon $start, Carbon $end): array
    {
        return [
            $user->hire_date ? $start->copy()->max($user->hire_date) : $start->copy(),
            $user->deactivated_at ? $end->copy()->min($user->deactivated_at->copy()->startOfDay()->subDay()) : $end->copy(),
        ];
    }

    /** @return array<string, mixed> The employee details printed on the payslip, frozen. */
    public function employee(User $user): array
    {
        $user->loadMissing(['department:id,name', 'profile']);

        return [
            'name' => $user->name,
            'matricule' => $user->matricule,
            'job_title' => $user->job_title,
            'department' => $user->department?->name,
            'category' => $user->currentContract()?->category?->label(),
            'hire_date' => $user->hire_date?->toDateString(),
            'cin' => $user->profile?->cin,
            'cnss_number' => $user->profile?->cnss_number,
        ];
    }

    /** Working days of accepted unpaid leave (sans solde) between two days, half days included. */
    private function unpaidDays(User $user, Carbon $from, Carbon $to): float
    {
        return (float) Demande::where('user_id', $user->id)
            ->where('type_conge', LeaveType::Unpaid)
            ->whereIn('etat', LeaveStatus::booked())
            ->whereDate('date_debut', '<=', $to)
            ->whereDate('date_fin', '>=', $from)
            ->get()
            ->sum(fn (Demande $leave) => $this->leaves->forUser($user)->leaveDays($leave->date_debut, $leave->date_fin, (bool) $leave->start_half, (bool) $leave->end_half, $from, $to));
    }

    /**
     * Unjustified absences from attendance between two days (0 when attendance is not tracked).
     *
     * @param  list<string>  $except  days already unpaid for another reason
     */
    private function absentDays(User $user, Carbon $from, Carbon $to, array $except = []): float
    {
        $to = $to->copy()->min(today()->subDay());
        if (! $this->attendance->isTracking($to) || $from->gt($to)) {
            return 0.0;
        }

        $days = array_filter($this->attendance->days(collect([$user]), $from, $to)[$user->id] ?? [], fn (array $day) => ! in_array($day['date'], $except, true));

        return (float) $this->attendance->totals($days)['absent_days'];
    }

    /**
     * Hours clocked in the month that are paid on top of the salary (0 when attendance is not tracked).
     *
     * @return array{0: array{25: float, 50: float, 100: float}, 1: float} Overtime by rate, and planned work on public holidays
     */
    private function clockedHours(User $user, Carbon $from, Carbon $to): array
    {
        $to = $to->copy()->min(today());
        if (! $this->attendance->isTracking($to) || $from->gt($to)) {
            return [['25' => 0.0, '50' => 0.0, '100' => 0.0], 0.0];
        }

        $totals = $this->attendance->totals($this->attendance->days(collect([$user]), $from, $to)[$user->id] ?? []);
        $hours = fn (string $key) => round($totals[$key] / 60, 2);

        return [['25' => $hours('overtime_25'), '50' => $hours('overtime_50'), '100' => $hours('overtime_100')], $hours('holiday')];
    }
}
