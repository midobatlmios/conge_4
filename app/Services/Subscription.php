<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A company's subscription (8.27): its billing cycle, its active employees and
 * an estimate of its next invoices. The invoices themselves are made by
 * App\Services\InvoiceGenerator (8.33) with the same rules:
 *
 * - Monthly: each month is invoiced on the 1st of the next one (active
 *   employees × the monthly price).
 * - Yearly: the year is invoiced when it starts, on the anniversary of
 *   billing_year_starts_on (active employees × the yearly price × 12).
 * - Changing the cycle waits for the next renewal (1st of next month, or the
 *   end of the paid year): next_billing_cycle from next_billing_cycle_on.
 */
class Subscription
{
    private ?CarbonImmutable $asOf = null;

    /** The same rules, seen on another day (the invoice command catching up). */
    public function asOf(CarbonImmutable $day): static
    {
        $copy = clone $this;
        $copy->asOf = $day->startOfDay();

        return $copy;
    }

    public function today(): CarbonImmutable
    {
        return $this->asOf ?? CarbonImmutable::today();
    }

    /** Accounts open today (deactivated ones are not billed). */
    public function activeEmployees(): int
    {
        return User::query()->whereNull('deactivated_at')->count();
    }

    /** @return array{monthly: int, yearly: int} DH per active employee per month. */
    public static function prices(): array
    {
        return ['monthly' => (int) config('billing.monthly_price'), 'yearly' => (int) config('billing.yearly_price')];
    }

    /** The day the current period ends and the next one starts. */
    public function renewal(Company $company): CarbonImmutable
    {
        if ($company->billing_cycle !== Company::YEARLY) {
            return $this->today()->startOfMonth()->addMonth();
        }

        $next = $this->yearStart($company);
        while ($next->lessThanOrEqualTo($this->today())) {
            $next = $next->addYearNoOverflow();
        }

        return $next;
    }

    /** A yearly company's current paid year: [first day, last day]. */
    public function currentYear(Company $company): ?array
    {
        if ($company->billing_cycle !== Company::YEARLY) {
            return null;
        }
        $end = $this->renewal($company);

        return [$end->subYearNoOverflow(), $end->subDay()];
    }

    /** A pending change whose day has come becomes the company's cycle. */
    public function applyDueChange(Company $company): void
    {
        if ($company->next_billing_cycle === null || $company->next_billing_cycle_on?->toImmutable()->greaterThan($this->today())) {
            return;
        }

        $company->update([
            'billing_cycle' => $company->next_billing_cycle,
            'billing_year_starts_on' => $company->next_billing_cycle === Company::YEARLY ? $company->next_billing_cycle_on : $company->billing_year_starts_on,
            'next_billing_cycle' => null,
            'next_billing_cycle_on' => null,
        ]);
    }

    /** Asks for $cycle from the next renewal; asking for the current one cancels a pending change. */
    public function changeCycle(Company $company, string $cycle): void
    {
        if (! in_array($cycle, [Company::MONTHLY, Company::YEARLY], true)) {
            throw new InvalidArgumentException("Unknown billing cycle {$cycle}.");
        }
        $this->applyDueChange($company);

        $company->update($cycle === $company->billing_cycle
            ? ['next_billing_cycle' => null, 'next_billing_cycle_on' => null]
            : ['next_billing_cycle' => $cycle, 'next_billing_cycle_on' => $this->renewal($company)]);
    }

    /**
     * The coming invoices, estimated with today's active employees.
     *
     * @return list<array{date: string, kind: 'month'|'year', from: string, to: string, employees: int, price: int, months: int, amount: int}>
     */
    public function nextInvoices(Company $company): array
    {
        $this->applyDueChange($company);
        $employees = $this->activeEmployees();
        $prices = self::prices();
        $renewal = $this->renewal($company);
        $pending = $company->next_billing_cycle;

        $month = fn (CarbonImmutable $start, CarbonImmutable $issued) => $this->line($issued, 'month', $start->startOfMonth(), $start->endOfMonth(), $employees, $prices['monthly'], 1);
        $year = fn (CarbonImmutable $start) => $this->line($start, 'year', $start, $start->addYearNoOverflow()->subDay(), $employees, $prices['yearly'], 12);

        if ($company->billing_cycle !== Company::YEARLY) {
            // This month, invoiced on the 1st of the next; then the year paid in advance, if asked.
            return $pending === Company::YEARLY ? [$month($this->today(), $renewal), $year($renewal)] : [$month($this->today(), $renewal)];
        }

        // The next year in advance; or, back to monthly, its first month invoiced after it ends.
        return $pending === Company::MONTHLY ? [$month($renewal, $renewal->startOfMonth()->addMonth())] : [$year($renewal)];
    }

    /** The company whose page this is (the current one). */
    public function company(): Company
    {
        return app(CurrentCompany::class)->get();
    }

    /** @return array{date: string, kind: 'month'|'year', from: string, to: string, employees: int, price: int, months: int, amount: int} */
    private function line(CarbonImmutable $date, string $kind, CarbonImmutable $from, CarbonImmutable $to, int $employees, int $price, int $months): array
    {
        return [
            'date' => $date->toDateString(),
            'kind' => $kind,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'employees' => $employees,
            'price' => $price,
            'months' => $months,
            'amount' => $employees * $price * $months,
        ];
    }

    private function yearStart(Company $company): CarbonImmutable
    {
        return ($company->billing_year_starts_on ?? $company->created_at)->toImmutable()->startOfDay();
    }
}
