<?php

use App\Models\Company;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\TwoCompanies;

/*
 * 8.35: the platform marks invoices paid; an invoice still unpaid 15 days
 * after its due date puts the company's space in read-only (sign in, view,
 * export; no creating or changing) with a banner, until it is paid.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    config(['billing.read_only_after_days' => 15]);
    $this->travelTo('2027-01-20 10:00');
});

function invoiceFor(Company $company, string $dueOn, array $attributes = []): Invoice
{
    return Invoice::create([
        'company_id' => $company->id, 'kind' => 'month', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
        'employees' => 3, 'unit_price' => 50, 'months' => 1, 'amount' => 150, 'company_name' => $company->name,
        'issued_on' => '2026-12-01', 'due_on' => $dueOn, ...$attributes,
    ]);
}

function departmentsOf(Company $company): int
{
    return app(CurrentCompany::class)->run($company, fn () => Department::query()->count());
}

function asPlatformAdmin(): void
{
    Auth::guard('platform')->setUser(PlatformAdmin::firstOrCreate(['email' => 'owner@platform.test'], ['name' => 'Owner', 'password' => 'a-long-password']));
}

function paymentUrl(Invoice $invoice): string
{
    return 'http://'.CompanyHost::adminHost().'/entreprises/'.$invoice->company_id.'/factures/'.$invoice->id.'/paiement';
}

test('15 days after the due date, an unpaid invoice makes the space read-only', function () {
    $invoice = invoiceFor($this->b->company, '2027-01-05'); // 15 days ago today

    // Looking and exporting still work, with the banner.
    $page = $this->actingAs($this->b->hr)->get('/dashboard')->assertOk()->inertiaPage();
    expect($page['props']['unpaid'])->toBe(['number' => $invoice->number, 'amount' => 150, 'due_on' => '2027-01-05']);
    $this->actingAs($this->b->admin)->get('/admin/indicators/export')->assertOk();

    // Creating and changing are refused, with the reason.
    $before = departmentsOf($this->b->company);
    $this->actingAs($this->b->admin)->from('/admin/departments')->post('/admin/departments', ['name' => 'Nouveau'])
        ->assertRedirect('/admin/departments')
        ->assertSessionHas('error', fn (string $message) => str_contains($message, $invoice->number));
    $this->actingAs($this->b->admin)->putJson('/admin/abonnement/formule', ['cycle' => 'yearly'])->assertForbidden();

    expect(departmentsOf($this->b->company))->toBe($before)
        ->and($this->b->company->fresh()->next_billing_cycle)->toBeNull();
});

test('before that, or once paid, nothing is blocked', function () {
    invoiceFor($this->b->company, '2027-01-06'); // 14 days ago
    invoiceFor($this->b->company, '2026-11-01', ['period_start' => '2026-10-01', 'paid_on' => '2026-11-20', 'payment_method' => 'virement']);

    $this->actingAs($this->b->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('unpaid', null));
    $this->actingAs($this->b->admin)->post('/admin/departments', ['name' => 'Nouveau'])->assertSessionHasNoErrors()->assertSessionMissing('error');

    expect(app(CurrentCompany::class)->run($this->b->company, fn () => Department::query()->where('name', 'Nouveau')->exists()))->toBeTrue();
});

test('another company\'s unpaid invoice changes nothing for this one', function () {
    invoiceFor($this->a->company, '2026-12-01');

    $this->actingAs($this->b->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('unpaid', null));
    $this->actingAs($this->b->admin)->post('/admin/departments', ['name' => 'Chez B'])->assertSessionMissing('error');
    $this->actingAs($this->a->admin)->post('/admin/departments', ['name' => 'Chez A'])->assertSessionHas('error');
});

test('a read-only space still lets people sign in, sign out and change language or password', function () {
    invoiceFor($this->b->company, '2026-12-01');

    $this->post($this->b->url('/login'), ['email' => $this->b->employee->email, 'password' => 'password'])->assertSessionMissing('error');
    $this->assertAuthenticatedAs($this->b->employee);

    $this->actingAs($this->b->employee)->put('/locale', ['locale' => 'en'])->assertSessionMissing('error');
    $this->actingAs($this->b->employee)->put('/settings/password', [
        'current_password' => 'password', 'password' => 'Nouveau-mot-de-passe-1', 'password_confirmation' => 'Nouveau-mot-de-passe-1',
    ])->assertSessionMissing('error');
    $this->actingAs($this->b->employee)->post('/logout')->assertSessionMissing('error');
    $this->assertGuest();
});

test('the platform marks an invoice paid, and the space opens again', function () {
    $invoice = invoiceFor($this->b->company, '2026-12-16');
    asPlatformAdmin();

    $this->post(paymentUrl($invoice), ['paid_on' => '2027-01-21', 'method' => 'virement'])->assertSessionHasErrors('paid_on'); // tomorrow
    $this->post(paymentUrl($invoice), ['paid_on' => '2026-11-30', 'method' => 'virement'])->assertSessionHasErrors('paid_on'); // before issued
    $this->post(paymentUrl($invoice), ['paid_on' => '2027-01-19', 'method' => 'bitcoin'])->assertSessionHasErrors('method');
    expect($invoice->fresh()->paid_on)->toBeNull();

    $this->post(paymentUrl($invoice), ['paid_on' => '2027-01-19', 'method' => 'cheque', 'reference' => 'CHQ 1234'])->assertSessionHas('success');

    $invoice->refresh();
    expect($invoice->paid_on->toDateString())->toBe('2027-01-19')
        ->and($invoice->payment_method)->toBe('cheque')
        ->and($invoice->payment_reference)->toBe('CHQ 1234')
        ->and($invoice->paid_recorded_by)->toBe('Owner')
        ->and($invoice->status())->toBe('paid');

    $this->actingAs($this->b->admin)->post('/admin/departments', ['name' => 'Après paiement'])->assertSessionMissing('error');
});

test('a payment recorded by mistake can be cancelled', function () {
    $invoice = invoiceFor($this->b->company, '2026-12-16', ['paid_on' => '2027-01-02', 'payment_method' => 'especes']);
    asPlatformAdmin();

    $this->post(paymentUrl($invoice), ['paid_on' => '2027-01-19', 'method' => 'cheque'])->assertStatus(409);
    $this->delete(paymentUrl($invoice))->assertSessionHas('success');

    expect($invoice->fresh()->paid_on)->toBeNull()
        ->and($this->b->company->overdueInvoice()?->id)->toBe($invoice->id);
});

test('only platform admins record payments, and only for the company\'s own invoices', function () {
    $invoice = invoiceFor($this->b->company, '2026-12-16');
    $other = invoiceFor($this->a->company, '2026-12-16');

    $this->actingAs($this->b->admin)->post(paymentUrl($invoice), ['paid_on' => '2027-01-19', 'method' => 'virement'])
        ->assertRedirect('http://'.CompanyHost::adminHost().'/login');

    asPlatformAdmin();
    $wrongCompany = 'http://'.CompanyHost::adminHost().'/entreprises/'.$this->b->company->id.'/factures/'.$other->id.'/paiement';
    $this->post($wrongCompany, ['paid_on' => '2027-01-19', 'method' => 'virement'])->assertNotFound();

    expect($invoice->fresh()->paid_on)->toBeNull()->and($other->fresh()->paid_on)->toBeNull();
});

test('the Abonnement page and the platform show each invoice\'s payment', function () {
    invoiceFor($this->b->company, '2026-12-16');
    invoiceFor($this->b->company, '2026-11-16', ['period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'paid_on' => '2026-11-10', 'payment_method' => 'virement', 'payment_reference' => 'VIR-9']);
    invoiceFor($this->b->company, '2027-01-31', ['period_start' => '2026-12-01', 'period_end' => '2026-12-31']);

    $issued = collect($this->actingAs($this->b->admin)->get('/admin/abonnement')->inertiaPage()['props']['issued']);
    expect($issued->pluck('status', 'from')->sortKeys()->all())->toBe(['2026-10-01' => 'paid', '2026-11-01' => 'late', '2026-12-01' => 'due']);

    asPlatformAdmin();
    $props = $this->get('http://'.CompanyHost::adminHost().'/entreprises/'.$this->b->company->id)->inertiaPage()['props'];
    expect($props['overdue'])->toBe(Invoice::withoutGlobalScopes()->whereDate('period_start', '2026-11-01')->value('number'))
        ->and(collect($props['invoices'])->firstWhere('status', 'paid'))->toMatchArray(['payment_method' => 'Virement', 'payment_reference' => 'VIR-9']);
});
