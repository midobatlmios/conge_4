<?php

use App\Models\CompanySetting;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.14: payroll runs, payslips and their files stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** Company settings, then a salaried employee with a CNSS number, in the current company. */
function payrollReady(User $employee, string $company, string $cnss): void
{
    CompanySetting::create(['name' => $company, 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'cnss_number' => substr($cnss, 0, 7)]);
    $employee->forceFill(['hire_date' => '2020-01-01'])->save();
    $employee->profile()->create(['cnss_number' => $cnss]);
    EmploymentContract::create(['user_id' => $employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2020-01-01']);
}

beforeEach(function () {
    $this->travelTo('2026-07-10');
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, fn () => payrollReady($this->a->employee, 'Atlas Distribution', '111111111'));
    $current->run($this->b->company, fn () => payrollReady($this->b->employee, 'Bennani Textile', '222222222'));

    // Both companies run payroll for June.
    $this->actingAs($this->a->hr)->post('/admin/payslips/prepare', ['month' => '2026-06'])->assertSessionHas('success');
    $this->actingAs($this->b->hr)->post('/admin/payslips/prepare', ['month' => '2026-06'])->assertSessionHas('success');

    $this->runA = PayrollRun::withoutGlobalScopes()->where('company_id', $this->a->company->id)->sole();
    $this->payslipA = Payslip::withoutGlobalScopes()->where('user_id', $this->a->employee->id)->sole();
});

test('each company has its own June run, with payslips for its own people only', function () {
    $runs = PayrollRun::withoutGlobalScopes()->get();

    expect($runs)->toHaveCount(2)
        ->and($runs->pluck('month')->map->format('Y-m')->unique()->all())->toBe(['2026-06'])
        ->and(Payslip::withoutGlobalScopes()->where('payroll_run_id', $this->runA->id)->pluck('user_id')->all())->not->toContain($this->b->employee->id)
        ->and($this->payslipA->company_id)->toBe($this->a->company->id);
});

test('company B gets 404 on company A\'s run, its files and its payslips', function () {
    $this->actingAs($this->a->hr)->get("/admin/payroll-runs/{$this->runA->id}/journal")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user,
            "/admin/payroll-runs/{$this->runA->id}/journal",
            "/admin/payroll-runs/{$this->runA->id}/cnss",
            "/bulletins/{$this->payslipA->id}/pdf",
        );
    }

    $this->actingAs($this->b->hr);
    foreach (['submit', 'lock', 'reopen', 'recalculate'] as $action) {
        $this->put("/admin/payroll-runs/{$this->runA->id}/{$action}")->assertNotFound();
    }
    $this->put("/admin/payslips/{$this->payslipA->id}/inputs", ['bonuses' => 999])->assertNotFound();
    expect($this->runA->fresh()->status)->toBe('draft');
});

test('company B\'s journal, CNSS file, payroll pages and export hold only its own people', function () {
    $runB = PayrollRun::sole(); // as B's HR: B's run only
    $this->actingAs($this->a->hr);
    $this->assertStringContainsString('111111111', $this->get("/admin/payroll-runs/{$this->runA->id}/cnss")->getContent());

    $this->actingAs($this->b->hr);
    $this->assertStringContainsString('222222222', $this->get("/admin/payroll-runs/{$runB->id}/cnss")->getContent());
    $this->assertCannotSee($this->get("/admin/payroll-runs/{$runB->id}/cnss"), '111111111');
    $this->assertCannotSee($this->get("/admin/payroll-runs/{$runB->id}/journal"), $this->a->employee->name, '111111111');
    $this->assertCannotSee($this->get('/admin/payslips?month=2026-06'), $this->a->employee->name);
    $this->assertCannotSee($this->get('/admin/payroll'), $this->a->employee->name);
    $this->assertCannotSee($this->get('/admin/payroll/export'), $this->a->employee->name);
});
