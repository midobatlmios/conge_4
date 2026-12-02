<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\EmploymentContract;
use App\Models\User;
use App\Services\PayslipCalculator;
use App\Support\CurrentCompany;
use App\Support\PayrollRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.15: each company keeps its own payroll rates, edited by its Administrateur. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** June 2026 payslip figures of a 10 000 DH employee hired in 2020, in the current company. */
function juneFigures(User $employee): array
{
    $calculator = app(PayslipCalculator::class);
    $user = User::with(['contracts', 'careerChanges', 'profile'])->find($employee->id);

    return $calculator->compute($calculator->inputs($user, now()->parse('2026-06-01')), now()->parse('2026-06-01'));
}

beforeEach(function () {
    $this->travelTo('2026-07-10');
    foreach ([$this->a, $this->b] as $people) {
        app(CurrentCompany::class)->run($people->company, function () use ($people) {
            $people->employee->forceFill(['hire_date' => '2020-01-01'])->save();
            EmploymentContract::create(['user_id' => $people->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2020-01-01']);
        });
    }
});

test('a new company starts with a copy of today\'s rates', function () {
    $company = Company::create(['name' => 'Nouvelle', 'slug' => 'nouvelle']);

    expect($company->payroll_settings['cnss_employee_rate'])->toBe(config('payroll.cnss_employee_rate'))
        ->and(app(CurrentCompany::class)->run($company, fn () => PayrollRates::get('ir_brackets')))->toEqual(config('payroll.ir_brackets'));
});

test('saving the page unchanged keeps every rate and every payslip figure', function () {
    $before = app(CurrentCompany::class)->run($this->a->company, fn () => juneFigures($this->a->employee));

    $this->actingAs($this->a->admin);
    $rates = $this->get('/admin/payroll-rates')->assertOk()->inertiaPage()['props']['rates'];
    $rates['employer'] = collect($rates['employer'])->mapWithKeys(fn ($e) => [$e['key'] => $e['rate']])->all();
    $this->put('/admin/payroll-rates', $rates)->assertSessionHasNoErrors();

    $stored = Company::find($this->a->company->id)->payroll_settings;
    expect($stored['cnss_employee_rate'])->toEqual(config('payroll.cnss_employee_rate'))
        ->and($stored['employer']['family']['rate'])->toEqual(config('payroll.employer.family.rate'))
        ->and(array_keys($stored['seniority']))->toBe(array_keys(config('payroll.seniority')))
        ->and($stored['bonus_presets'])->toBe(config('payroll.bonus_presets'))
        ->and(app(CurrentCompany::class)->run($this->a->company, fn () => juneFigures($this->a->employee)))->toEqual($before);
});

test('a company\'s new rates apply to its payslips only', function () {
    $this->actingAs($this->b->admin);
    $rates = $this->get('/admin/payroll-rates')->inertiaPage()['props']['rates'];
    $rates['employer'] = collect($rates['employer'])->mapWithKeys(fn ($e) => [$e['key'] => $e['rate']])->all();
    $this->put('/admin/payroll-rates', [...$rates, 'cnss_employee_rate' => 5, 'cnss_ceiling' => 7000])->assertSessionHasNoErrors();

    $current = app(CurrentCompany::class);
    // B: 5 % of 7 000 (the gross with 10 % seniority is above the new ceiling). A: 4.48 % of 6 000.
    expect($current->run($this->b->company, fn () => juneFigures($this->b->employee))['cnss'])->toEqual(350.0)
        ->and($current->run($this->a->company, fn () => juneFigures($this->a->employee))['cnss'])->toEqual(268.8);

    $this->actingAs($this->a->admin)->get('/admin/payroll-rates')->assertInertia(fn ($page) => $page
        ->where('rates.cnss_employee_rate', 4.48)->where('rates.cnss_ceiling', 6000));
});

test('IR brackets must rise and only the last one is open', function () {
    $this->actingAs($this->a->admin);
    $rates = $this->get('/admin/payroll-rates')->inertiaPage()['props']['rates'];
    $rates['employer'] = collect($rates['employer'])->mapWithKeys(fn ($e) => [$e['key'] => $e['rate']])->all();
    $rates['ir_brackets'][2]['upper_annual'] = 1000;

    $this->put('/admin/payroll-rates', $rates)->assertSessionHasErrors('ir_brackets');
});

test('only the Administrateur sees and changes the rates', function () {
    foreach ([$this->a->hr, $this->a->employee, User::factory()->create(['role' => Role::Payroll])] as $user) {
        $this->actingAs($user)->get('/admin/payroll-rates')->assertForbidden();
        $this->actingAs($user)->put('/admin/payroll-rates', [])->assertForbidden();
    }
});
