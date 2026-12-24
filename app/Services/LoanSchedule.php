<?php

namespace App\Services;

use App\Enums\LoanKind;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Loans and advances in the monthly payroll (roadmap 7.9): what to deduct when
 * a month is prepared, and the repayments once it is validated. A month being
 * prepared repays nothing yet, so it can be recalculated or thrown away.
 */
class LoanSchedule
{
    /**
     * What a month deducts, by employee: advances first, then the oldest loan.
     * PayslipCalculator lowers an amount when the salary does not allow it.
     *
     * @return Collection<array-key, covariant list<array{loan_id: int, kind: string, label: string, balance: float, due: float, amount: float}>>
     */
    public function due(PayrollRun $run): Collection
    {
        $loans = Loan::with('payments')->whereDate('first_month', '<=', $run->month)->orderBy('first_month')->orderBy('id')->get();
        if ($loans->isEmpty()) {
            return collect();
        }
        $elsewhere = $this->inOtherOpenMonths($run);

        return $loans
            ->sortBy(fn (Loan $loan) => $loan->kind === LoanKind::Advance ? 0 : 1)
            ->groupBy('user_id')
            ->map(fn (Collection $own) => $own->map(function (Loan $loan) use ($elsewhere) {
                $balance = round($loan->balance() - ($elsewhere[$loan->id] ?? 0), 2);
                $due = min($balance, (float) $loan->instalment);

                return ['loan_id' => $loan->id, 'kind' => $loan->kind->value, 'label' => $loan->label(), 'balance' => $balance, 'due' => $due, 'amount' => $due];
            })->filter(fn (array $line) => $line['balance'] > 0)->values()->all())
            ->filter(fn (array $lines) => $lines !== []);
    }

    /**
     * Payslips deducting more than what is left to pay: the loan was repaid,
     * changed or removed since they were calculated.
     *
     * @return list<string> The employees' names.
     */
    public function conflicts(PayrollRun $run): array
    {
        $payslips = $run->payslips()->get()->filter(fn (Payslip $payslip) => $this->deducted($payslip) !== []);
        $loans = Loan::with('payments')->whereIn('user_id', $payslips->pluck('user_id'))->get()->keyBy('id');

        return $payslips
            ->filter(fn (Payslip $payslip) => collect($this->deducted($payslip))
                ->contains(fn (array $line) => $line['amount'] > ($loans->get($line['loan_id'])?->balance() ?? 0)))
            ->map(fn (Payslip $payslip) => $payslip->figures['employee']['name'])
            ->values()->all();
    }

    /** Records the repayments of a month that has just been validated. */
    public function record(PayrollRun $run, User $by): void
    {
        foreach ($run->payslips()->get() as $payslip) {
            foreach ($this->deducted($payslip) as $line) {
                LoanPayment::create([
                    'loan_id' => $line['loan_id'], 'payslip_id' => $payslip->id, 'amount' => $line['amount'],
                    'paid_on' => today(), 'recorded_by' => $by->id,
                ]);
            }
        }
    }

    /** @return array<int, float> Already planned by loan in other months not validated yet: not to deduct twice. */
    private function inOtherOpenMonths(PayrollRun $run): array
    {
        return Payslip::where('payroll_run_id', '!=', $run->id)
            ->whereHas('run', fn ($query) => $query->where('status', '!=', 'locked'))->get()
            ->flatMap(fn (Payslip $payslip) => $this->deducted($payslip))
            ->groupBy('loan_id')
            ->map(fn (Collection $lines) => (float) $lines->sum('amount'))->all();
    }

    /** @return list<array<string, mixed>> The loan lines a payslip really deducts. */
    private function deducted(Payslip $payslip): array
    {
        return array_values(array_filter($payslip->figures['loan_lines'] ?? [], fn (array $line) => $line['amount'] > 0));
    }
}
