<?php

use App\Models\Company;
use App\Models\Invoice;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\TwoCompanies;

/*
 * 8.33: invoices:generate — monthly invoices for the employees active during
 * the month, yearly ones in advance with complements for employees added,
 * cycle changes, numbering across the platform, nothing invoiced twice.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    config(['billing.monthly_price' => 50, 'billing.yearly_price' => 40, 'billing.payment_days' => 15]);
});

/** The company signed up on $day, with its accounts opened that day. */
function signedUpOn(Company $company, string $day, array $billing = []): void
{
    $company->forceFill(['created_at' => $day.' 09:00'] + $billing)->save();
    $company->users()->update(['created_at' => $day.' 09:00']);
}

function invoicesOn(string $day): void
{
    test()->artisan('invoices:generate', ['--date' => $day])->assertSuccessful();
}

/** @return list<array<string, mixed>> */
function invoicesOf(Company $company): array
{
    return $company->invoices()->orderBy('id')->get()->map(fn (Invoice $invoice) => [
        'kind' => $invoice->kind,
        'from' => $invoice->period_start->toDateString(),
        'to' => $invoice->period_end->toDateString(),
        'employees' => $invoice->employees,
        'amount' => $invoice->amount,
    ])->all();
}

function employeeOf(Company $company, string $joined, ?string $left = null): User
{
    return User::factory()->forCompany($company)->create(['created_at' => $joined, 'deactivated_at' => $left]);
}

beforeEach(function () {
    signedUpOn($this->a->company, '2026-01-01');
    signedUpOn($this->b->company, '2026-10-10');
});

test('monthly: anyone whose account was open during the month is invoiced for the whole month', function () {
    $this->b->employee->forceFill(['deactivated_at' => '2026-11-01 08:00'])->save(); // left on the 1st: counts
    employeeOf($this->b->company, '2026-11-30 17:00');                               // joined on the 30th: counts
    employeeOf($this->b->company, '2026-10-12 09:00', '2026-10-31 18:00');           // left before: doesn't
    employeeOf($this->b->company, '2026-12-01 08:00');                               // joined after: doesn't

    invoicesOn('2026-11-01');
    invoicesOn('2026-12-01');

    // October from sign-up (the 10th): the three accounts and the one who left on the 31st.
    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'month', 'from' => '2026-10-01', 'to' => '2026-10-31', 'employees' => 4, 'amount' => 200],
        ['kind' => 'month', 'from' => '2026-11-01', 'to' => '2026-11-30', 'employees' => 4, 'amount' => 200],
    ]);

    $november = $this->b->company->invoices()->latest('id')->first();
    expect($november->unit_price)->toBe(50)
        ->and($november->months)->toBe(1)
        ->and($november->issued_on->toDateString())->toBe('2026-12-01')
        ->and($november->due_on->toDateString())->toBe('2026-12-16')
        ->and($november->company_name)->toBe('Société B');
});

test('running again, or later in the month, invoices nothing twice', function () {
    invoicesOn('2026-12-01');
    invoicesOn('2026-12-01');
    invoicesOn('2026-12-17');

    expect($this->b->company->invoices()->count())->toBe(1)
        ->and(invoicesOf($this->b->company)[0]['from'])->toBe('2026-11-01');
});

test('a company that signed up after the month ended is not invoiced for it', function () {
    signedUpOn($this->b->company, '2026-12-01');

    invoicesOn('2026-12-01');

    expect($this->b->company->invoices()->count())->toBe(0);
});

test('numbers follow each other across companies, per year, and each company sees its own invoices only', function () {
    invoicesOn('2026-12-01');
    invoicesOn('2027-01-01');

    expect(Invoice::withoutGlobalScopes()->orderBy('id')->pluck('number')->all())
        ->toBe(['FA-2026-00001', 'FA-2026-00002', 'FA-2027-00001', 'FA-2027-00002']);

    $mine = app(CurrentCompany::class)->run($this->b->company, fn () => Invoice::query()->pluck('company_id')->unique()->all());
    expect($mine)->toBe([$this->b->company->id])
        ->and($this->a->company->invoices()->count())->toBe(2);
});

test('yearly: the year is invoiced when it starts, then complements for employees added', function () {
    signedUpOn($this->b->company, '2026-03-15', ['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2026-03-15']);

    invoicesOn('2026-03-15');

    // Joins in the year's 2nd month (15 April – 14 May): invoiced once it ends, for 11 months.
    employeeOf($this->b->company, '2026-04-20 09:00');
    invoicesOn('2026-05-14');
    expect($this->b->company->invoices()->count())->toBe(1);
    invoicesOn('2026-05-15');

    // Someone leaves, a replacement joins: the place was paid for, nothing more.
    $this->b->employee->forceFill(['deactivated_at' => '2026-06-01 18:00'])->save();
    employeeOf($this->b->company, '2026-06-20 09:00');
    invoicesOn('2026-07-20');

    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'year', 'from' => '2026-03-15', 'to' => '2027-03-14', 'employees' => 3, 'amount' => 1440],
        ['kind' => 'adjustment', 'from' => '2026-04-15', 'to' => '2027-03-14', 'employees' => 1, 'amount' => 440],
    ]);

    $complement = $this->b->company->invoices()->where('kind', 'adjustment')->first();
    expect($complement->months)->toBe(11)
        ->and($complement->parent_id)->toBe($this->b->company->invoices()->where('kind', 'year')->value('id'));
});

test('yearly: a missed day is caught up, month after month', function () {
    signedUpOn($this->b->company, '2026-03-15', ['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2026-03-15']);
    employeeOf($this->b->company, '2026-03-20 09:00'); // 1st month
    employeeOf($this->b->company, '2026-05-02 09:00'); // 2nd month

    invoicesOn('2026-07-01');

    // The year with the accounts open on its first day, then one complement per month that added someone.
    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'year', 'from' => '2026-03-15', 'to' => '2027-03-14', 'employees' => 3, 'amount' => 1440],
        ['kind' => 'adjustment', 'from' => '2026-03-15', 'to' => '2027-03-14', 'employees' => 1, 'amount' => 480],
        ['kind' => 'adjustment', 'from' => '2026-04-15', 'to' => '2027-03-14', 'employees' => 1, 'amount' => 440],
    ]);
});

test('the last month of a year is completed on the renewal day, before the next year', function () {
    signedUpOn($this->b->company, '2025-03-15', ['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2025-03-15']);
    invoicesOn('2025-03-15');
    employeeOf($this->b->company, '2026-03-01 09:00'); // the 12th month: 15 February – 14 March

    invoicesOn('2026-03-15');

    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'year', 'from' => '2025-03-15', 'to' => '2026-03-14', 'employees' => 3, 'amount' => 1440],
        ['kind' => 'year', 'from' => '2026-03-15', 'to' => '2027-03-14', 'employees' => 4, 'amount' => 1920],
        ['kind' => 'adjustment', 'from' => '2026-02-15', 'to' => '2026-03-14', 'employees' => 1, 'amount' => 40],
    ]);
});

test('monthly to yearly: the last month is invoiced monthly, the year starts on the 1st', function () {
    signedUpOn($this->b->company, '2026-10-01', ['next_billing_cycle' => 'yearly', 'next_billing_cycle_on' => '2026-12-01']);

    invoicesOn('2026-12-01');

    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'month', 'from' => '2026-11-01', 'to' => '2026-11-30', 'employees' => 3, 'amount' => 150],
        ['kind' => 'year', 'from' => '2026-12-01', 'to' => '2027-11-30', 'employees' => 3, 'amount' => 1440],
    ])->and($this->b->company->fresh()->billing_cycle)->toBe('yearly');

    // December is in the paid year: no monthly invoice for it.
    invoicesOn('2027-01-01');
    expect($this->b->company->invoices()->count())->toBe(2);
});

test('yearly to monthly: the month the year ends in counts the employees after it only', function () {
    signedUpOn($this->b->company, '2025-03-15', ['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2025-03-15']);
    invoicesOn('2025-03-15');
    $this->b->company->update(['next_billing_cycle' => 'monthly', 'next_billing_cycle_on' => '2026-03-15']);
    $this->b->employee->forceFill(['deactivated_at' => '2026-03-10 18:00'])->save(); // left during the paid year

    invoicesOn('2026-03-15');
    invoicesOn('2026-04-01');

    expect(invoicesOf($this->b->company))->toBe([
        ['kind' => 'year', 'from' => '2025-03-15', 'to' => '2026-03-14', 'employees' => 3, 'amount' => 1440],
        ['kind' => 'month', 'from' => '2026-03-01', 'to' => '2026-03-31', 'employees' => 2, 'amount' => 100],
    ])->and($this->b->company->fresh()->billing_cycle)->toBe('monthly');
});

test('a suspended company is not invoiced', function () {
    $this->b->company->suspend();

    invoicesOn('2026-12-01');

    expect($this->b->company->invoices()->count())->toBe(0)
        ->and($this->a->company->invoices()->count())->toBe(1);
});

test('the platform\'s company page lists its invoices, not another company\'s', function () {
    invoicesOn('2026-12-01');
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));

    $invoices = $this->get('http://'.CompanyHost::adminHost().'/entreprises/'.$this->b->company->id)->assertOk()->inertiaPage()['props']['invoices'];

    expect($invoices)->toHaveCount(1)
        ->and($invoices[0])->toMatchArray(['number' => 'FA-2026-00002', 'kind' => 'Mensuelle', 'from' => '2026-11-01', 'employees' => 3, 'amount' => 150]);
});
