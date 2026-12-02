<?php

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\TwoCompanies;

/*
 * 8.34: the invoices on the company's Abonnement page, downloadable as PDF
 * by its Administrateur (and by the platform), never by another company.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-12-02 10:00');
    config(['billing.monthly_price' => 50, 'billing.yearly_price' => 40, 'billing.payment_days' => 15]);
    foreach ([$this->a->company, $this->b->company] as $company) {
        $company->forceFill(['created_at' => '2026-10-01 09:00'])->save();
        $company->users()->update(['created_at' => '2026-10-01 09:00']);
    }
    app(CurrentCompany::class)->run($this->b->company, fn () => CompanySetting::create(['name' => 'Société B SARL', 'ice' => '001234567000089', 'address' => '12 rue B', 'city' => 'Rabat']));

    $this->artisan('invoices:generate', ['--date' => '2026-12-01'])->assertSuccessful();
    $this->invoiceA = $this->a->company->invoices()->sole();
    $this->invoiceB = $this->b->company->invoices()->sole();
});

test('the Abonnement page lists the company\'s own invoices', function () {
    $issued = $this->actingAs($this->b->admin)->get('/admin/abonnement')->assertOk()->inertiaPage()['props']['issued'];

    expect($issued)->toBe([[
        'id' => $this->invoiceB->id, 'number' => $this->invoiceB->number, 'kind' => 'month', 'from' => '2026-11-01', 'to' => '2026-11-30',
        'employees' => 3, 'amount' => 150, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-16', 'status' => 'due', 'paid_on' => null,
    ]]);

    $this->assertCannotSee($this->actingAs($this->b->admin)->get('/admin/abonnement'), $this->invoiceA->number);
    $this->actingAs($this->a->admin)->get('/admin/abonnement')->assertSee($this->invoiceA->number);
});

test('the Administrateur downloads an invoice as PDF', function () {
    $response = $this->actingAs($this->b->admin)->get('/admin/abonnement/factures/'.$this->invoiceB->id)->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain("facture-{$this->invoiceB->number}.pdf")
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('only the Administrateur downloads invoices, and only its company\'s', function () {
    $url = '/admin/abonnement/factures/'.$this->invoiceB->id;

    $this->actingAs($this->b->hr)->get($url)->assertForbidden();
    $this->actingAs($this->b->employee)->get($url)->assertForbidden();
    $this->assertNotFoundFor($this->b->admin, '/admin/abonnement/factures/'.$this->invoiceA->id);
    $this->actingAs($this->a->admin)->get('/admin/abonnement/factures/'.$this->invoiceA->id)->assertOk();
});

test('the PDF shows the company\'s details as they were when invoiced', function () {
    app(CurrentCompany::class)->run($this->b->company, fn () => CompanySetting::query()->sole()->update(['name' => 'Nouveau nom', 'ice' => '999']));

    $html = view('pdf.invoice', ['invoice' => $this->invoiceB->fresh(), 'issuer' => config('billing.issuer')])->render();

    expect($html)->toContain($this->invoiceB->number)
        ->toContain('Société B SARL')
        ->toContain('ICE 001234567000089')
        ->toContain('12 rue B, Rabat')
        ->toContain('Abonnement mensuel — novembre 2026')
        ->toContain('16/12/2026')
        ->toContain('150 DH')
        ->not->toContain('Nouveau nom');
});

test('the platform downloads a company\'s invoice from its page, not through another company', function () {
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));
    $url = fn (Company $company, Invoice $invoice) => 'http://'.CompanyHost::adminHost().'/entreprises/'.$company->id.'/factures/'.$invoice->id;

    $this->get($url($this->b->company, $this->invoiceB))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get($url($this->b->company, $this->invoiceA))->assertNotFound();
});

test('company users cannot download from the platform', function () {
    $url = 'http://'.CompanyHost::adminHost().'/entreprises/'.$this->b->company->id.'/factures/'.$this->invoiceB->id;

    $this->actingAs($this->b->admin)->get($url)->assertRedirect('http://'.CompanyHost::adminHost().'/login');
});
