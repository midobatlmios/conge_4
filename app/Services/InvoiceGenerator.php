<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Makes a company's due invoices (8.33), with the rules of App\Services\Subscription.
 * Safe to run every day: a period already invoiced is never invoiced again,
 * and a missed day is caught up the next.
 *
 * - Monthly: the month just ended, for every employee whose account was open
 *   at some point in it (joined on the 31st or left on the 1st: the whole
 *   month), × the monthly price.
 * - Yearly: the year when it starts, for the accounts open on its first day,
 *   × the yearly price × 12. Then, as each month of the year ends, employees
 *   above those already paid for are invoiced for the months left, the month
 *   they joined included ("complément"). Someone who leaves frees a place:
 *   their replacement isn't charged again.
 * - The month a yearly company goes back to monthly in is invoiced monthly
 *   for the days after its paid year.
 */
class InvoiceGenerator
{
    public function __construct(private Subscription $subscription) {}

    /** @return list<Invoice> The invoices made this time. */
    public function run(Company $company, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $subscription = $this->subscription->asOf($today);
        $subscription->applyDueChange($company);

        return DB::transaction(function () use ($company, $today, $subscription) {
            $made = [];
            $made[] = $this->lastMonth($company, $today);
            if ($company->billing_cycle === Company::YEARLY) {
                $made[] = $this->year($company, $today, ...$subscription->currentYear($company));
            }

            // The months of the current year and the one before (its last month ends on the renewal day).
            $years = $company->invoices()->where('kind', Invoice::YEAR)->whereDate('period_start', '<=', $today)
                ->orderByDesc('period_start')->limit(2)->get()->reverse();
            foreach ($years as $year) {
                array_push($made, ...$this->adjustments($company, $today, $year));
            }

            return array_values(array_filter($made));
        });
    }

    /** Accounts open at some point between the two days (both included). */
    public function activeEmployees(Company $company, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return $company->users()
            ->where('created_at', '<=', $to->endOfDay())
            ->where(fn ($query) => $query->whereNull('deactivated_at')->orWhere('deactivated_at', '>=', $from->startOfDay()))
            ->count();
    }

    private function lastMonth(Company $company, CarbonImmutable $today): ?Invoice
    {
        $start = $today->subMonthNoOverflow()->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $signedUp = $company->created_at->toImmutable()->startOfDay();

        if ($signedUp->greaterThan($end) || $company->invoices()->where('kind', Invoice::MONTH)->whereDate('period_start', $start)->exists()) {
            return null;
        }

        // Still (or already) in a paid year when the month ended: nothing to invoice for it.
        $yearStart = ($company->billing_year_starts_on ?? $company->created_at)->toImmutable()->startOfDay();
        if ($company->billing_cycle === Company::YEARLY && $yearStart->lessThanOrEqualTo($end)) {
            return null;
        }
        if ($company->invoices()->where('kind', Invoice::YEAR)->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $end)->exists()) {
            return null;
        }

        // From sign-up, or from the day after a paid year that ended during the month.
        $yearEnd = $company->invoices()->where('kind', Invoice::YEAR)->whereBetween('period_end', [$start->toDateString(), $end->toDateString()])->max('period_end');
        $from = max($start, $signedUp, $yearEnd ? CarbonImmutable::parse($yearEnd)->addDay() : $start);

        return $this->make($company, $today, Invoice::MONTH, $start, $end, $this->activeEmployees($company, $from, $end), 'monthly', 1);
    }

    private function year(Company $company, CarbonImmutable $today, CarbonImmutable $start, CarbonImmutable $end): ?Invoice
    {
        if ($company->invoices()->where('kind', Invoice::YEAR)->whereDate('period_start', $start)->exists()) {
            return null;
        }

        return $this->make($company, $today, Invoice::YEAR, $start, $end, $this->activeEmployees($company, $start, $start), 'yearly', 12);
    }

    /** @return list<Invoice> */
    private function adjustments(Company $company, CarbonImmutable $today, Invoice $year): array
    {
        $made = [];
        $yearStart = $year->period_start->toImmutable();
        $paid = $year->employees;
        $existing = $company->invoices()->where('parent_id', $year->id)->get()->keyBy(fn (Invoice $invoice) => $invoice->period_start->toDateString());

        for ($month = 0; $month < 12; $month++) {
            $from = $yearStart->addMonthsNoOverflow($month);
            $to = $yearStart->addMonthsNoOverflow($month + 1)->subDay();
            if ($to->greaterThanOrEqualTo($today)) {
                break;
            }

            if ($done = $existing->get($from->toDateString())) {
                $paid += $done->employees;

                continue;
            }

            $added = $this->activeEmployees($company, $from, $to) - $paid;
            if ($added > 0) {
                $made[] = $this->make($company, $today, Invoice::ADJUSTMENT, $from, $year->period_end->toImmutable(), $added, 'yearly', 12 - $month, $year);
                $paid += $added;
            }
        }

        return $made;
    }

    /**
     * The company's legal details as they are today (Paramètres → Entreprise), kept
     * with the invoice: a later change leaves issued invoices as they were.
     *
     * @return array<string, string|null>
     */
    private function customer(Company $company): array
    {
        $settings = $company->settings()->withoutGlobalScope(CompanyScope::class)->first();

        return [
            'name' => $settings?->name ?: $company->name,
            ...collect(['legal_form', 'address', 'city', 'ice', 'rc', 'if_number', 'email'])->mapWithKeys(fn (string $key) => [$key => $settings?->{$key} ?: null])->all(),
        ];
    }

    private function make(Company $company, CarbonImmutable $today, string $kind, CarbonImmutable $from, CarbonImmutable $to, int $employees, string $cycle, int $months, ?Invoice $parent = null): ?Invoice
    {
        if ($employees <= 0) {
            return null;
        }
        $price = Subscription::prices()[$cycle];

        return Invoice::create([
            'company_id' => $company->id,
            'kind' => $kind,
            'parent_id' => $parent?->id,
            'period_start' => $from->toDateString(),
            'period_end' => $to->toDateString(),
            'employees' => $employees,
            'unit_price' => $price,
            'months' => $months,
            'amount' => $employees * $price * $months,
            'company_name' => $company->name,
            'customer' => $this->customer($company),
            'issued_on' => $today->toDateString(),
            'due_on' => $today->addDays((int) config('billing.payment_days'))->toDateString(),
        ]);
    }
}
