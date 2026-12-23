<?php

use App\Models\BenefitMembership;
use App\Models\BenefitPlan;
use App\Models\EmploymentContract;
use App\Models\Loan;
use App\Models\Payslip;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 7.8 and 7.9: a company's plans, members, loans and what they do to its payslips stay its own. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-10');
    app(CurrentCompany::class)->run($this->a->company, function () {
        $plan = BenefitPlan::create(['kind' => 'retraite', 'name' => 'CIMR Alpha', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8]);
        $this->membership = $plan->memberships()->create(['user_id' => $this->a->employee->id, 'starts_on' => '2026-01-01']);
        $this->loan = Loan::create(['user_id' => $this->a->employee->id, 'kind' => 'pret', 'reason' => 'Motif Alpha', 'amount' => 900, 'instalment' => 300, 'granted_on' => '2026-05-01', 'first_month' => '2026-06-01']);
        $this->plan = $plan;
    });
});

test('B sees none of A\'s plans, members and loans', function () {
    foreach (['/admin/retraite-mutuelle' => 'CIMR Alpha', '/admin/prets' => 'Motif Alpha'] as $url => $text) {
        expect($this->actingAs($this->a->hr)->get($url)->assertOk()->getContent())->toContain($text);
        $this->assertCannotSee($this->actingAs($this->b->hr)->get($url), $text, $this->a->employee->name);
    }
});

test('B changes nothing of A\'s', function () {
    $this->actingAs($this->b->admin);
    $this->put("/admin/retraite-mutuelle/{$this->plan->id}", [])->assertNotFound();
    $this->put("/admin/retraite-mutuelle/{$this->plan->id}/fin", ['ended_on' => '2026-06-10'])->assertNotFound();
    $this->delete("/admin/retraite-mutuelle/{$this->plan->id}")->assertNotFound();
    $this->post("/admin/retraite-mutuelle/{$this->plan->id}/adhesions", ['user_ids' => [$this->b->employee->id], 'starts_on' => '2026-06-01'])->assertNotFound();
    $this->put("/admin/adhesions/{$this->membership->id}", ['starts_on' => '2026-06-01'])->assertNotFound();
    $this->delete("/admin/adhesions/{$this->membership->id}")->assertNotFound();
    $this->put("/admin/prets/{$this->loan->id}", [])->assertNotFound();
    $this->post("/admin/prets/{$this->loan->id}/remboursements", ['amount' => 1, 'paid_on' => '2026-06-01'])->assertNotFound();
    $this->delete("/admin/prets/{$this->loan->id}")->assertNotFound();

    // Nor A's people in B's own plan or loans; the same plan name is free in B.
    $this->post('/admin/retraite-mutuelle', ['kind' => 'retraite', 'name' => 'CIMR Alpha', 'base' => 'brut', 'employee_share' => 3, 'employer_share' => 3.9, 'deductible' => true])->assertSessionHasNoErrors();
    $own = app(CurrentCompany::class)->run($this->b->company, fn () => BenefitPlan::sole());
    $this->post("/admin/retraite-mutuelle/{$own->id}/adhesions", ['user_ids' => [$this->a->employee->id], 'starts_on' => '2026-06-01'])->assertSessionHasErrors('user_ids.0');
    $this->post('/admin/prets', ['user_id' => $this->a->employee->id, 'kind' => 'avance', 'amount' => 10, 'granted_on' => '2026-06-01', 'first_month' => '2026-06'])->assertSessionHasErrors('user_id');

    app(CurrentCompany::class)->run($this->a->company, function () {
        expect(BenefitMembership::sole()->ends_on)->toBeNull()->and(Loan::sole()->balance())->toEqual(900);
    });
});

test('each payroll deducts its own company\'s plans and loans only', function () {
    foreach ([$this->a, $this->b] as $company) {
        // Hired this year: no seniority bonus.
        $company->employee->update(['hire_date' => '2026-01-01']);
        app(CurrentCompany::class)->run($company->company, fn () => EmploymentContract::create(['user_id' => $company->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2026-01-01']));
        $this->actingAs($company->admin)->post('/admin/payslips/prepare', ['month' => '2026-06'])->assertSessionHas('success');
    }
    $figures = fn ($company) => app(CurrentCompany::class)->run($company->company, fn () => Payslip::where('user_id', $company->employee->id)->sole()->figures);

    expect($figures($this->a))->toMatchArray(['benefits' => 600, 'advances' => 300])
        ->and($figures($this->b))->toMatchArray(['benefits' => 0, 'advances' => 0]);
});
