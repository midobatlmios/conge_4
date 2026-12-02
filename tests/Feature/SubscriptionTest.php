<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\TwoCompanies;

/* 8.27: the company's "Abonnement" page (Administrateur only). */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-02 10:00');
    config(['billing.monthly_price' => 50, 'billing.yearly_price' => 40]);
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> The page's props as $user sees them. */
function subscriptionPage(User $user): array
{
    return test()->actingAs($user)->get('/admin/abonnement')->assertOk()->inertiaPage()['props'];
}

test('only the Administrateur opens it', function () {
    subscriptionPage($this->b->admin);

    $this->actingAs($this->b->hr)->get('/admin/abonnement')->assertForbidden();
    $this->actingAs($this->b->employee)->get('/admin/abonnement')->assertForbidden();
    $this->actingAs($this->b->hr)->put('/admin/abonnement/formule', ['cycle' => 'yearly'])->assertForbidden();
});

test('active employees are the company\'s open accounts', function () {
    $this->b->employee->forceFill(['deactivated_at' => now()])->save();

    // Company B: admin and HR left open; company A's three never count.
    expect(subscriptionPage($this->b->admin)['employees'])->toBe(2)
        ->and(subscriptionPage($this->a->admin)['employees'])->toBe(3);
});

test('monthly: this month is invoiced on the 1st of the next one', function () {
    $props = subscriptionPage($this->b->admin);

    expect($props['company']['cycle'])->toBe('monthly')
        ->and($props['company']['renewal'])->toBe('2027-01-01')
        ->and($props['invoices'])->toBe([[
            'date' => '2027-01-01', 'kind' => 'month', 'from' => '2026-12-01', 'to' => '2026-12-31',
            'employees' => 3, 'price' => 50, 'months' => 1, 'amount' => 150,
        ]]);
});

test('yearly: the next year is invoiced in advance on its anniversary', function () {
    $this->b->company->update(['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2025-03-15']);

    $props = subscriptionPage($this->b->admin);

    expect($props['company']['year'])->toBe(['from' => '2026-03-15', 'to' => '2027-03-14'])
        ->and($props['invoices'])->toBe([[
            'date' => '2027-03-15', 'kind' => 'year', 'from' => '2027-03-15', 'to' => '2028-03-14',
            'employees' => 3, 'price' => 40, 'months' => 12, 'amount' => 1440,
        ]]);
});

test('switching to yearly waits for the 1st of next month, then the year starts', function () {
    $this->actingAs($this->b->admin)->put('/admin/abonnement/formule', ['cycle' => 'yearly'])->assertSessionHas('success');

    $props = subscriptionPage($this->b->admin);
    expect($props['company']['cycle'])->toBe('monthly')
        ->and($props['company']['pending'])->toBe(['cycle' => 'yearly', 'on' => '2027-01-01'])
        ->and(collect($props['invoices'])->pluck('amount', 'kind')->all())->toBe(['month' => 150, 'year' => 1440]);

    Carbon::setTestNow('2027-01-01 08:00');
    $props = subscriptionPage($this->b->admin);
    expect($props['company']['cycle'])->toBe('yearly')
        ->and($props['company']['pending'])->toBeNull()
        ->and($props['company']['year'])->toBe(['from' => '2027-01-01', 'to' => '2027-12-31']);
});

test('switching back to monthly waits for the end of the paid year, and can be cancelled', function () {
    $this->b->company->update(['billing_cycle' => 'yearly', 'billing_year_starts_on' => '2026-03-15']);
    $this->actingAs($this->b->admin)->put('/admin/abonnement/formule', ['cycle' => 'monthly']);

    $props = subscriptionPage($this->b->admin);
    expect($props['company']['pending'])->toBe(['cycle' => 'monthly', 'on' => '2027-03-15'])
        ->and($props['invoices'][0])->toMatchArray(['date' => '2027-04-01', 'kind' => 'month', 'from' => '2027-03-01', 'amount' => 150]);

    $this->put('/admin/abonnement/formule', ['cycle' => 'yearly']);
    expect(subscriptionPage($this->b->admin)['company']['pending'])->toBeNull();
});

test('a change in company B leaves company A alone', function () {
    $this->a->company->update(['name' => 'Atlas Distribution']);
    $this->actingAs($this->b->admin)->put('/admin/abonnement/formule', ['cycle' => 'yearly']);

    expect(Company::find(Company::FIRST)->next_billing_cycle)->toBeNull()
        ->and(subscriptionPage($this->a->admin)['company']['name'])->toBe($this->a->company->name);
    $this->assertCannotSee($this->actingAs($this->b->admin)->get('/admin/abonnement'), $this->a->company->name);
});

test('an unknown cycle is refused', function () {
    $this->actingAs($this->b->admin)->put('/admin/abonnement/formule', ['cycle' => 'weekly'])->assertSessionHasErrors('cycle');
});
