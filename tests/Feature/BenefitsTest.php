<?php

use App\Enums\Role;
use App\Models\BenefitMembership;
use App\Models\BenefitPlan;
use App\Models\Departure;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\AnnualTaxReturn;
use App\Services\PayslipCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.8: retirement and health insurance plans, their members and the payslip. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-07-10 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
    // Hired less than 2 years ago: no seniority bonus, so gross = salary.
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Karim Alaoui', 'hire_date' => '2025-01-01']);
    EmploymentContract::create(['user_id' => $this->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2025-01-01']);
});

function benefitPlan(array $data = []): BenefitPlan
{
    return BenefitPlan::create(['kind' => 'retraite', 'name' => 'CIMR Al Kamil', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8, 'deductible' => true, ...$data]);
}

function memberOf(BenefitPlan $plan, User $user, string $from = '2025-01-01', ?string $to = null): BenefitMembership
{
    return $plan->memberships()->create(['user_id' => $user->id, 'starts_on' => $from, 'ends_on' => $to]);
}

/** @return array<string, mixed> The figures of an employee's month. */
function monthOf(User $user, string $month = '2026-06-01', array $change = []): array
{
    $calculator = app(PayslipCalculator::class);

    return $calculator->compute([...$calculator->inputs($user->fresh(), now()->parse($month)), ...$change], now()->parse($month));
}

test('retirement and health plans: the employee\'s shares before tax, the employer\'s in its contributions', function () {
    $plain = monthOf($this->employee);
    memberOf(benefitPlan(), $this->employee);
    memberOf(benefitPlan(['kind' => 'sante', 'name' => 'Mutuelle', 'base' => 'forfait', 'employee_share' => 150, 'employer_share' => 200]), $this->employee);

    $p = monthOf($this->employee);

    // 10 000 gross: CNSS 268.80, AMO 226, CIMR 600, mutuelle 150. Frais pro 25 % = 2 500.
    // Net imposable 10 000 − 2 500 − 268.80 − 226 − 750 = 6 255.20 → 20 % − 833.33 = 417.71.
    expect($p['benefits'])->toEqual(750)
        ->and($p['taxable'])->toEqual(6255.2)
        ->and($p['ir'])->toEqual(417.71)
        ->and($p['deductions'])->toEqual(1662.51)
        ->and($p['net'])->toEqual(8337.49)
        // The employer pays 780 + 200 more; gross, CNSS and AMO do not move.
        ->and($p['employer_benefits'])->toEqual(980)
        ->and($p['employer_total'])->toEqual(round($plain['employer_total'] + 980, 2))
        ->and($p['cost'])->toEqual(round($plain['cost'] + 980, 2))
        ->and([$p['gross'], $p['cnss'], $p['amo']])->toEqual([$plain['gross'], $plain['cnss'], $plain['amo']])
        ->and($plain['benefits'])->toEqual(0);
});

test('a plan on the salary above the CNSS ceiling; one that does not lower the tax', function () {
    memberOf(benefitPlan(['name' => 'CIMR Al Mounassib', 'base' => 'au_dessus', 'employee_share' => 10, 'employer_share' => 13]), $this->employee);
    $p = monthOf($this->employee);
    // 10 000 − 6 000 = 4 000.
    expect($p['benefit_lines'][0])->toMatchArray(['base' => 4000.0, 'rate' => 0.1, 'amount' => 400.0])
        ->and($p['employer_benefits'])->toEqual(520);

    $before = $p['taxable'];
    memberOf(benefitPlan(['kind' => 'sante', 'name' => 'Option dentaire', 'base' => 'forfait', 'employee_share' => 100, 'employer_share' => 0, 'deductible' => false]), $this->employee);
    $p = monthOf($this->employee);
    expect($p['benefits'])->toEqual(500)->and($p['deductible_benefits'])->toEqual(400)->and($p['taxable'])->toEqual($before);
});

test('contributions run from the month of the first day to the month of the last', function () {
    memberOf(benefitPlan(), $this->employee, '2026-05-20', '2026-06-02');

    expect(monthOf($this->employee, '2026-04-01')['benefits'])->toEqual(0)
        ->and(monthOf($this->employee, '2026-05-01')['benefits'])->toEqual(600)
        ->and(monthOf($this->employee, '2026-06-01')['benefits'])->toEqual(600)
        ->and(monthOf($this->employee, '2026-07-01')['benefits'])->toEqual(0);
});

test('a fixed amount never takes more than the salary of the month', function () {
    memberOf(benefitPlan(['kind' => 'sante', 'name' => 'Mutuelle', 'base' => 'forfait', 'employee_share' => 500, 'employer_share' => 500]), $this->employee);

    // 25 unpaid days out of 26: 384.62 gross, 367.39 after CNSS and AMO... the rest is not deducted.
    $p = monthOf($this->employee, change: ['unpaid_days' => 25]);
    expect($p['benefits'])->toEqual(round($p['gross'] - $p['cnss'] - $p['amo'], 2))
        ->and($p['benefit_lines'][0]['due'])->toEqual(500)
        ->and($p['net'])->toEqual(0)
        ->and($p['employer_benefits'])->toEqual(500);
});

test('HR creates a plan and enrols employees; Paie only reads; nobody enrols themselves', function () {
    $data = ['kind' => 'retraite', 'name' => 'CIMR', 'contract_number' => 'A-12', 'base' => 'brut', 'employee_share' => 6, 'employer_share' => 7.8, 'deductible' => true];
    $this->actingAs($this->paie)->post('/admin/retraite-mutuelle', $data)->assertForbidden();
    $this->actingAs($this->employee)->get('/admin/retraite-mutuelle')->assertForbidden();
    $this->actingAs($this->hr)->post('/admin/retraite-mutuelle', [...$data, 'employee_share' => 60])->assertSessionHasErrors('employee_share');
    $this->actingAs($this->hr)->post('/admin/retraite-mutuelle', $data)->assertSessionHasNoErrors();
    $plan = BenefitPlan::sole();
    $this->actingAs($this->hr)->post('/admin/retraite-mutuelle', $data)->assertSessionHasErrors('name');

    $join = fn (array $ids) => $this->actingAs($this->hr)->post("/admin/retraite-mutuelle/{$plan->id}/adhesions", ['user_ids' => $ids, 'starts_on' => '2026-07-01']);
    $join([$this->hr->id])->assertSessionHasErrors('user_ids.0');
    $join([$this->employee->id, $this->paie->id])->assertSessionHasNoErrors();
    $join([$this->employee->id])->assertSessionHasErrors('user_ids');
    expect(BenefitMembership::count())->toBe(2);
    $this->assertDatabaseHas('personal_data_accesses', ['subject_id' => $this->employee->id, 'action' => 'benefit']);

    $this->actingAs($this->paie)->get('/admin/retraite-mutuelle')->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Benefits')->has('plans', 1)->has('plans.0.members', 2)->where('ceiling', 6000));
    $this->actingAs($this->hr)->get("/admin/users/{$this->employee->id}")->assertInertia(fn (Assert $page) => $page->where('benefits.0.plan', 'CIMR'));
});

test('a membership is corrected, ended and joined again; its number is encrypted', function () {
    $membership = memberOf(benefitPlan(), $this->employee, '2026-01-01');
    $url = "/admin/adhesions/{$membership->id}";

    $this->actingAs($this->employee)->put($url, ['starts_on' => '2026-01-01'])->assertForbidden();
    $this->actingAs($this->hr)->put($url, ['starts_on' => '2026-01-01', 'ends_on' => '2025-12-01'])->assertSessionHasErrors('ends_on');
    $this->actingAs($this->hr)->put($url, ['member_number' => 'CIMR-998', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31'])->assertSessionHasNoErrors();
    expect($membership->fresh()->member_number)->toBe('CIMR-998')
        ->and(DB::table('benefit_memberships')->value('member_number'))->not->toContain('CIMR-998');

    $again = fn (string $from) => $this->actingAs($this->hr)->post("/admin/retraite-mutuelle/{$membership->benefit_plan_id}/adhesions", ['user_ids' => [$this->employee->id], 'starts_on' => $from]);
    $again('2026-03-15')->assertSessionHasErrors('user_ids');
    $again('2026-06-01')->assertSessionHasNoErrors();
    // The first one can no longer run into the second.
    $this->put($url, ['starts_on' => '2026-01-01', 'ends_on' => null])->assertSessionHasErrors('starts_on');

    $this->delete($url)->assertSessionHasNoErrors();
    expect(BenefitMembership::count())->toBe(1);

    // Their own membership is somebody else's to change.
    $own = memberOf(BenefitPlan::sole(), $this->hr);
    $this->put("/admin/adhesions/{$own->id}", ['starts_on' => '2026-01-01'])->assertForbidden();
    $this->delete("/admin/adhesions/{$own->id}")->assertForbidden();
});

test('ending a plan ends its memberships; a plan with members is not deleted', function () {
    $plan = benefitPlan();
    $membership = memberOf($plan, $this->employee);

    $this->actingAs($this->hr)->delete("/admin/retraite-mutuelle/{$plan->id}")->assertSessionHasErrors('plan');
    $this->put("/admin/retraite-mutuelle/{$plan->id}/fin", ['ended_on' => '2026-06-30'])->assertSessionHasNoErrors();
    expect($membership->fresh()->ends_on->toDateString())->toBe('2026-06-30')
        ->and($plan->fresh()->ended_on->toDateString())->toBe('2026-06-30');

    $this->post("/admin/retraite-mutuelle/{$plan->id}/adhesions", ['user_ids' => [$this->paie->id], 'starts_on' => '2026-07-01'])->assertStatus(422);
    $this->put("/admin/adhesions/{$membership->id}", ['starts_on' => '2025-01-01', 'ends_on' => null])->assertSessionHasErrors('ends_on');

    $unused = benefitPlan(['name' => 'Erreur']);
    $this->delete("/admin/retraite-mutuelle/{$unused->id}")->assertSessionHasNoErrors();
    expect(BenefitPlan::count())->toBe(1);
});

test('new rates reach a month being prepared with « Recalculer », never a validated one', function () {
    $plan = benefitPlan();
    memberOf($plan, $this->employee);
    $this->actingAs($this->paie)->post('/admin/payslips/prepare', ['month' => '2026-06']);
    $run = PayrollRun::sole();
    $this->get('/admin/payslips?month=2026-06')->assertInertia(fn (Assert $page) => $page->where('outdated', 0)->where('payslips.0.benefits', 600));

    $this->actingAs($this->hr)->put("/admin/retraite-mutuelle/{$plan->id}", [...$plan->only(['name', 'employer_share', 'deductible']), 'kind' => 'retraite', 'base' => 'brut', 'employee_share' => 3])->assertSessionHasNoErrors();
    expect(Payslip::sole()->figures['benefits'])->toEqual(600);
    $this->actingAs($this->paie)->get('/admin/payslips?month=2026-06')->assertInertia(fn (Assert $page) => $page->where('outdated', 1));
    $this->put("/admin/payroll-runs/{$run->id}/recalculate");
    expect(Payslip::sole()->figures['benefits'])->toEqual(300);

    $run->update(['status' => 'locked']);
    $plan->update(['employee_share' => 12]);
    $this->put("/admin/payroll-runs/{$run->id}/recalculate")->assertForbidden();
    expect(Payslip::sole()->figures['benefits'])->toEqual(300);
});

test('the PDFs, the journal and the yearly return include them', function () {
    memberOf(benefitPlan(), $this->employee)->update(['member_number' => 'M-77']);
    memberOf(benefitPlan(['kind' => 'sante', 'name' => 'Hors impôt', 'base' => 'forfait', 'employee_share' => 50, 'employer_share' => 0, 'deductible' => false]), $this->employee);
    $this->actingAs($this->paie)->post('/admin/payslips/prepare', ['month' => '2026-06']);
    $run = PayrollRun::sole();
    $payslip = Payslip::sole();

    $html = view('pdf.payslip', ['p' => $payslip->figures, 'month' => $run->month, 'company' => App\Models\CompanySetting::current(), 'logo' => null])->render();
    expect($html)->toContain('CIMR Al Kamil')->toContain('M-77')->toContain('7,8 %')->toContain('Hors impôt');
    $this->get("/bulletins/{$payslip->id}/pdf")->assertOk();

    $sheet = PhpOffice\PhpSpreadsheet\IOFactory::load($this->get("/admin/payroll-runs/{$run->id}/journal")->getFile()->getPathname());
    $journal = collect($sheet->getSheet(0)->toArray())->flatten();
    expect($journal)->toContain('Retraite et assurance salarié')->toContain('dont retraite et assurance');
    // The CNSS sheet keeps the CNSS's own contributions: 21.09 % of 10 000 less what the ceiling saves.
    $cnss = collect($sheet->getSheet(1)->toArray(null, false, false))->first(fn (array $row) => $row[1] === 'Karim Alaoui');
    expect($cnss[7])->toEqual(round($payslip->figures['employer_total'] - 780, 2));

    $run->update(['status' => 'locked']);
    $annual = app(AnnualTaxReturn::class);
    $line = $annual->lines($annual->payslips(2026))[0];
    // CNSS 268.80 + AMO 226 + CIMR 600, without the plan that is not deductible.
    expect($line['contributions'])->toEqual(1094.8)
        ->and($line['taxable'])->toEqual(round($line['gross'] - $line['deductions'], 2));
});

test('the employee sees their plans; leaving the company ends them', function () {
    $membership = memberOf(benefitPlan(), $this->employee);
    $this->actingAs($this->employee)->get('/settings/payslips')->assertInertia(fn (Assert $page) => $page->has('benefits', 1)->where('benefits.0.plan', 'CIMR Al Kamil'));

    Departure::forceCreate(['user_id' => $this->employee->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-07-09', 'notice_days' => 30, 'notice_worked' => true]);
    $this->artisan('departures:close')->assertSuccessful();
    expect($membership->fresh()->ends_on->toDateString())->toBe('2026-07-09');
});
