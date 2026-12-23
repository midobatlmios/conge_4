<?php

use App\Enums\Role;
use App\Models\Departure;
use App\Models\EmploymentContract;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.9: loans and salary advances, deducted by the payroll until paid off. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-04-10 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
    // Net salary of an ordinary month: 8 903.64 DH, so a loan takes 890.36 at most.
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Karim Alaoui', 'hire_date' => '2025-01-01']);
    EmploymentContract::create(['user_id' => $this->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2025-01-01']);
});

/** What HR types. */
function loanData(User $user, array $data = []): array
{
    return ['user_id' => $user->id, 'kind' => 'pret', 'reason' => 'Scolarité', 'amount' => 2000, 'instalment' => 800, 'granted_on' => '2026-03-20', 'first_month' => '2026-04', ...$data];
}

function lend(User $user, array $data = []): Loan
{
    return Loan::create([...loanData($user, $data), 'first_month' => ($data['first_month'] ?? '2026-04').'-01']);
}

/** Prepares a month, as Paie. */
function prepareMonth(string $month): PayrollRun
{
    test()->actingAs(test()->paie)->post('/admin/payslips/prepare', ['month' => $month])->assertSessionHas('success');

    return PayrollRun::whereDate('month', "{$month}-01")->sole();
}

/** Paie sends it, RH validates it. */
function validateMonth(PayrollRun $run): void
{
    test()->actingAs(test()->paie)->put("/admin/payroll-runs/{$run->id}/submit")->assertSessionHas('success');
    test()->actingAs(test()->hr)->put("/admin/payroll-runs/{$run->id}/lock")->assertSessionHas('success');
}

function slipOf(PayrollRun $run): Payslip
{
    return $run->payslips()->where('user_id', test()->employee->id)->sole();
}

/** The payslip form, with the month's deduction for registered loans. */
function adjust(Payslip $payslip, array $loans, array $more = [])
{
    return test()->actingAs(test()->paie)->put("/admin/payslips/{$payslip->id}/inputs", [
        'unpaid_days' => 0, 'absent_days' => 0, 'overtime_hours' => ['25' => 0, '50' => 0, '100' => 0], 'bonuses' => [], 'advances' => [], 'loans' => $loans, ...$more,
    ]);
}

test('a loan is deducted every month until paid off, then no more', function () {
    $this->actingAs($this->hr)->post('/admin/prets', loanData($this->employee))->assertSessionHasNoErrors();
    $loan = Loan::sole();
    $deducted = [];

    foreach (['2026-04', '2026-05', '2026-06', '2026-07'] as $month) {
        $this->travelTo("{$month}-25");
        $run = prepareMonth($month);
        // Nothing is repaid before the month is validated.
        $before = $loan->fresh()->balance();
        $deducted[] = slipOf($run)->figures['advances'];
        validateMonth($run);
        expect($loan->fresh()->balance())->toEqual($before - end($deducted));
    }

    expect($deducted)->toEqual([800, 800, 400, 0])
        ->and($loan->fresh()->balance())->toEqual(0)
        ->and(LoanPayment::count())->toBe(3);
    $figures = slipOf(PayrollRun::whereDate('month', '2026-05-01')->sole())->figures;
    expect($figures['loan_lines'][0])->toMatchArray(['label' => 'Prêt : Scolarité', 'amount' => 800, 'remaining' => 400])
        // After tax: only the net moves.
        ->and($figures['net'])->toEqual(round($figures['gross'] - $figures['deductions'] - 800, 2));
});

test('the payslip PDF shows what is left to pay', function () {
    lend($this->employee);
    $run = prepareMonth('2026-04');
    $html = view('pdf.payslip', ['p' => slipOf($run)->figures, 'month' => $run->month, 'company' => App\Models\CompanySetting::current(), 'logo' => null])->render();

    expect($html)->toContain('Prêt : Scolarité (reste dû : 1 200,00 DH)');
});

test('a loan takes a tenth of the net salary at most, whatever HR or Paie types', function () {
    $post = fn (array $data) => $this->actingAs($this->hr)->post('/admin/prets', loanData($this->employee, $data));
    $post(['amount' => 9000, 'instalment' => 1000])->assertSessionHasErrors('instalment');
    $post(['amount' => 9000, 'instalment' => 500])->assertSessionHasNoErrors();
    // Both loans together.
    $post(['amount' => 9000, 'instalment' => 500])->assertSessionHasErrors('instalment');
    $post(['amount' => 9000, 'instalment' => 390])->assertSessionHasNoErrors();

    $run = prepareMonth('2026-04');
    $payslip = slipOf($run);
    expect($payslip->figures['advances'])->toEqual(890);
    adjust($payslip, [['loan_id' => Loan::first()->id, 'amount' => 2000]])->assertSessionHasErrors('loans');

    // 13 unpaid days: half the salary, so half the deduction; the rest stays due.
    adjust($payslip, [], ['unpaid_days' => 13])->assertSessionHasNoErrors();
    $figures = $payslip->fresh()->figures;
    expect($figures['advances'])->toEqual(floor(($figures['gross'] - $figures['deductions']) * 10) / 100)
        ->and($figures['loan_lines'][0]['remaining'] + $figures['loan_lines'][1]['remaining'])->toEqual(round(18000 - $figures['advances'], 2));
    $this->get('/admin/payslips?month=2026-04')->assertInertia(fn (Assert $page) => $page->where('payslips.0.reduced', true));
});

test('an advance is deducted in one go, before loans, as far as the salary allows', function () {
    $this->actingAs($this->hr)->post('/admin/prets', loanData($this->employee, ['kind' => 'avance', 'reason' => null, 'amount' => 3000, 'instalment' => null]))->assertSessionHasNoErrors();
    expect((float) Loan::sole()->instalment)->toEqual(3000);
    lend($this->employee, ['first_month' => '2026-03', 'granted_on' => '2026-02-01']);

    $payslip = slipOf(prepareMonth('2026-04'));
    expect(array_column($payslip->figures['loan_lines'], 'amount'))->toEqual([3000, 800])
        ->and($payslip->figures['loan_lines'][0]['label'])->toBe('Avance sur salaire');

    // Paie typed another advance: what is left goes to the registered ones, the net is never negative.
    adjust($payslip, [], ['advances' => [['label' => 'Acompte', 'amount' => 7000]]])->assertSessionHasNoErrors();
    $figures = $payslip->fresh()->figures;
    expect($figures['net'])->toEqual(0)
        ->and(array_column($figures['loan_lines'], 'amount'))->toEqual([1903.64, 0]);
});

test('Paie puts off or changes one month\'s deduction; recalculating keeps the choice', function () {
    $loan = lend($this->employee);
    $run = prepareMonth('2026-04');
    $payslip = slipOf($run);

    adjust($payslip, [['loan_id' => $loan->id, 'amount' => 0]])->assertSessionHasNoErrors();
    $this->put("/admin/payroll-runs/{$run->id}/recalculate");
    expect($payslip->fresh()->figures['advances'])->toEqual(0);
    $this->get('/admin/payslips?month=2026-04')->assertInertia(fn (Assert $page) => $page->where('outdated', 0)->where('payslips.0.inputs.loans.0.due', 800));

    validateMonth($run);
    expect(LoanPayment::count())->toBe(0)
        // It simply lasts a month longer.
        ->and(slipOf(prepareMonth('2026-03'))->figures['advances'])->toEqual(0);
    $this->travelTo('2026-05-10');
    expect(slipOf(prepareMonth('2026-05'))->figures['advances'])->toEqual(800);
});

test('two months open at once do not deduct the same balance twice', function () {
    lend($this->employee, ['amount' => 1000, 'first_month' => '2026-03']);
    $march = prepareMonth('2026-03');
    $april = prepareMonth('2026-04');

    expect(slipOf($march)->figures['advances'])->toEqual(800)
        ->and(slipOf($april)->figures['advances'])->toEqual(200);
    validateMonth($march);
    validateMonth($april);
    expect(Loan::sole()->balance())->toEqual(0);
});

test('a direct repayment between the calculation and the validation blocks it until recalculated', function () {
    $loan = lend($this->employee);
    $run = prepareMonth('2026-04');
    $pay = fn (array $data = []) => $this->actingAs($this->hr)->post("/admin/prets/{$loan->id}/remboursements", ['amount' => 1500, 'paid_on' => '2026-04-10', 'note' => 'Virement', ...$data]);
    $pay(['amount' => 2000.01])->assertSessionHasErrors('amount');
    $pay(['paid_on' => '2026-03-01'])->assertSessionHasErrors('paid_on');

    $this->actingAs($this->paie)->put("/admin/payroll-runs/{$run->id}/submit");
    $pay()->assertSessionHasNoErrors();
    $this->put("/admin/payroll-runs/{$run->id}/lock")->assertSessionHas('error');
    expect($run->fresh()->status)->toBe('ready')->and(LoanPayment::count())->toBe(1);

    $this->put("/admin/payroll-runs/{$run->id}/reopen");
    $this->actingAs($this->paie)->put("/admin/payroll-runs/{$run->id}/submit")->assertSessionHas('error');
    $this->get('/admin/payslips?month=2026-04')->assertInertia(fn (Assert $page) => $page->where('outdated', 1));
    $this->put("/admin/payroll-runs/{$run->id}/recalculate");
    expect(slipOf($run)->figures['advances'])->toEqual(500);
    validateMonth($run);
    expect($loan->fresh()->balance())->toEqual(0);

    // A payslip's repayment is final; one typed by hand can be removed.
    [$direct, $payroll] = [LoanPayment::whereNull('payslip_id')->sole(), LoanPayment::whereNotNull('payslip_id')->sole()];
    $this->actingAs($this->hr)->delete("/admin/prets/remboursements/{$payroll->id}")->assertForbidden();
    $this->delete("/admin/prets/remboursements/{$direct->id}")->assertSessionHasNoErrors();
    expect($loan->fresh()->balance())->toEqual(1500);
});

test('advances typed for a salary that then fell: the month is not sent with a negative net', function () {
    $run = prepareMonth('2026-04');
    adjust(slipOf($run), [], ['advances' => [['label' => 'Acompte', 'amount' => 8000]]])->assertSessionHasNoErrors();
    EmploymentContract::where('user_id', $this->employee->id)->sole()->update(['gross_salary' => '5000']);
    $this->put("/admin/payroll-runs/{$run->id}/recalculate");

    $this->put("/admin/payroll-runs/{$run->id}/submit")->assertSessionHas('error');
    expect($run->fresh()->status)->toBe('draft');
});

test('a loan changes freely until the first repayment, then only its pace and reason', function () {
    $loan = lend($this->employee);
    $put = fn (array $data) => $this->actingAs($this->hr)->put("/admin/prets/{$loan->id}", loanData($this->employee, $data));

    $put(['amount' => 1000, 'instalment' => 1200])->assertSessionHasErrors('instalment');
    $put(['first_month' => '2026-02'])->assertSessionHasErrors('first_month');
    $put(['amount' => 3000, 'instalment' => 500, 'first_month' => '2026-05'])->assertSessionHasNoErrors();
    expect((float) $loan->fresh()->amount)->toEqual(3000)->and($loan->fresh()->first_month->toDateString())->toBe('2026-05-01');

    $loan->payments()->create(['amount' => 100, 'paid_on' => '2026-04-01']);
    $put(['amount' => 9999, 'instalment' => 600, 'reason' => 'Santé'])->assertSessionHasNoErrors();
    expect((float) $loan->fresh()->amount)->toEqual(3000)
        ->and((float) $loan->fresh()->instalment)->toEqual(600)
        ->and($loan->fresh()->reason)->toBe('Santé');
    $this->delete("/admin/prets/{$loan->id}")->assertSessionHasErrors('loan');

    $other = lend($this->employee);
    $this->delete("/admin/prets/{$other->id}")->assertSessionHasNoErrors();
    expect(Loan::count())->toBe(1);
});

test('who may record one: Admin and RH, never their own; Paie reads; the employee sees theirs', function () {
    $this->actingAs($this->paie)->post('/admin/prets', loanData($this->employee))->assertForbidden();
    $this->actingAs($this->employee)->get('/admin/prets')->assertForbidden();
    $this->actingAs($this->hr)->post('/admin/prets', loanData($this->hr))->assertForbidden();
    $own = lend($this->hr);
    $this->put("/admin/prets/{$own->id}", loanData($this->hr))->assertForbidden();
    $this->post("/admin/prets/{$own->id}/remboursements", ['amount' => 1, 'paid_on' => '2026-04-01'])->assertForbidden();
    $this->delete("/admin/prets/{$own->id}")->assertForbidden();

    $this->post('/admin/prets', loanData($this->employee))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('personal_data_accesses', ['subject_id' => $this->employee->id, 'action' => 'loan']);
    // Amounts and reason are encrypted, like salaries.
    $row = DB::table('loans')->where('user_id', $this->employee->id)->first();
    expect([$row->amount, $row->instalment, $row->reason])->not->toContain('2000')->not->toContain('800')->not->toContain('Scolarité');

    $this->actingAs($this->paie)->get('/admin/prets')->assertInertia(fn (Assert $page) => $page->component('Admin/Loans')->has('loans', 2));
    $this->actingAs($this->employee)->get('/settings/payslips')->assertInertia(fn (Assert $page) => $page->has('loans', 1)->where('loans.0.balance', 2000)->where('loans.0.months_left', 3));
});

test('at a departure HR sees what is still owed; the settlement does not deduct it', function () {
    lend($this->employee);
    $this->actingAs($this->hr)->post("/admin/users/{$this->employee->id}/departure", ['reason' => 'demission', 'notified_on' => '2026-04-01', 'last_day' => '2026-05-31', 'notice_days' => 60, 'notice_worked' => true])->assertSessionHasNoErrors();

    $departure = Departure::sole();
    expect($departure->present()['owed'])->toEqual(2000)
        ->and(collect($departure->settlement['lines'])->pluck('amount')->min())->toBeGreaterThanOrEqual(0);
    $this->get("/admin/users/{$this->employee->id}")->assertInertia(fn (Assert $page) => $page->where('departure.owed', 2000)->where('loans.0.balance', 2000));
});
