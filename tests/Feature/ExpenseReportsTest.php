<?php

use App\Enums\Role;
use App\Models\ApprovalDelegation;
use App\Models\EmploymentContract;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\ExpenseReport;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\PayrollJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/* 7.3: expense reports, their approval, and the refund on the payslip. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    Storage::fake('uploads');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
    $this->manager = User::factory()->create(['role' => Role::User]);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Sara Alami', 'manager_id' => $this->manager->id, 'hire_date' => '2026-01-01']);
    EmploymentContract::create(['user_id' => $this->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2026-01-01']);
});

/** A report with one expense, at a given step. */
function expenseReport(User $user, string $status = 'draft', float $amount = 200, ?float $approved = null): ExpenseReport
{
    $report = ExpenseReport::create(['user_id' => $user->id, 'title' => 'Tanger', 'status' => $status, 'submitted_at' => $status === 'draft' ? null : now(), 'decided_at' => $status === 'approved' ? now() : null]);
    Storage::disk('uploads')->put($path = "companies/1/expenses/{$report->id}.jpg", 'x');
    $report->items()->create(['category' => 'Repas', 'spent_on' => '2026-06-10', 'amount' => $amount, 'approved_amount' => $approved ?? $amount, 'receipt_path' => $path, 'receipt_name' => 'ticket.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);

    return $report;
}

test('an employee files a report: receipt needed, amount capped at the category\'s ceiling', function () {
    $this->actingAs($this->employee)->post('/notes-de-frais', ['title' => 'Tanger'])->assertRedirect();
    $report = ExpenseReport::sole();
    // A new company starts with categories, without ceilings.
    $this->get("/notes-de-frais/{$report->id}")->assertInertia(fn (Assert $page) => $page->has('categories', 6)->where('can.edit', true));
    $meals = ExpenseCategory::where('name', 'Repas')->sole();
    $meals->update(['ceiling' => 150]);

    $expense = ['expense_category_id' => $meals->id, 'spent_on' => '2026-06-10', 'amount' => 200, 'receipt' => UploadedFile::fake()->image('ticket.jpg')];
    $url = "/notes-de-frais/{$report->id}/depenses";
    $this->put("/notes-de-frais/{$report->id}/envoyer")->assertSessionHas('error'); // empty
    $this->post($url, [...$expense, 'receipt' => null])->assertSessionHasErrors('receipt');
    $this->post($url, [...$expense, 'receipt' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('receipt');
    $this->post($url, [...$expense, 'spent_on' => '2026-06-16'])->assertSessionHasErrors('spent_on');
    $this->post($url, $expense)->assertSessionHasNoErrors();

    $item = ExpenseItem::sole();
    expect($item)->amount->toBe(200.0)->approved_amount->toBe(150.0)->ceiling->toBe(150.0);
    Storage::disk('uploads')->assertExists($item->receipt_path);
    expect($item->receipt_path)->toStartWith("companies/{$this->employee->company_id}/expenses/");

    // Removing the expense removes its file.
    $this->delete("/depenses/{$item->id}")->assertSessionHasNoErrors();
    Storage::disk('uploads')->assertMissing($item->receipt_path);
});

test('manager, then HR, approve; each step only by the right person', function () {
    $report = expenseReport($this->employee);
    $url = "/notes-de-frais/{$report->id}";

    // A draft is the employee's own business.
    $this->actingAs($this->manager)->get($url)->assertForbidden();
    $this->actingAs($this->hr)->get($url)->assertForbidden();

    $this->actingAs($this->employee)->put("{$url}/envoyer")->assertSessionHas('success');
    expect($report->fresh()->status)->toBe('submitted')->and($this->manager->notifications()->count())->toBe(1);
    $this->post("{$url}/depenses", [])->assertForbidden(); // sent: no more changes
    $this->put("{$url}/accepter")->assertForbidden();
    // Not HR's turn yet, nor ever a stranger's.
    $this->actingAs($this->hr)->put("{$url}/accepter")->assertForbidden();
    $stranger = User::factory()->create(['role' => Role::User]);
    $this->actingAs($stranger)->get($url)->assertForbidden();
    $this->get("/depenses/{$report->items()->sole()->id}/justificatif")->assertForbidden();

    $this->actingAs($this->manager)->get('/notes-de-frais')->assertInertia(fn (Assert $page) => $page->has('toDecide', 1));
    $this->get("/depenses/{$report->items()->sole()->id}/justificatif")->assertOk();
    $this->assertDatabaseHas('personal_data_accesses', ['subject_id' => $this->employee->id, 'action' => 'expense_receipt']);
    $this->put("{$url}/accepter")->assertSessionHas('success');
    expect($report->fresh()->status)->toBe('manager_approved')->and($this->hr->notifications()->count())->toBe(1);
    $this->put("{$url}/accepter")->assertForbidden();
    // Paie follows, but does not decide.
    $this->actingAs($this->paie)->get($url)->assertOk();
    $this->put("{$url}/accepter")->assertForbidden();

    // HR settles the amount, never above what was spent.
    $item = $report->items()->sole();
    $this->actingAs($this->hr)->put("{$url}/accepter", ['amounts' => [$item->id => 201]])->assertSessionHasErrors("amounts.{$item->id}");
    $this->put("{$url}/accepter", ['amounts' => [$item->id => 180.5]])->assertSessionHasNoErrors();
    expect($report->fresh())->status->toBe('approved')->decided_by->toBe($this->hr->id)
        ->and($item->fresh()->approved_amount)->toBe(180.5)
        ->and($this->employee->notifications()->sole()->data['message'])->toContain('180,50 DH');
});

test('a refused report can be corrected and sent again', function () {
    $report = expenseReport($this->employee, 'submitted');
    $url = "/notes-de-frais/{$report->id}";

    $this->actingAs($this->manager)->put("{$url}/refuser", [])->assertSessionHasErrors('refusal_reason');
    $this->put("{$url}/refuser", ['refusal_reason' => 'Ticket illisible'])->assertSessionHasNoErrors();
    $this->actingAs($this->employee)->get($url)->assertInertia(fn (Assert $page) => $page->where('report.refusal_reason', 'Ticket illisible')->where('can.edit', true));

    $this->put("{$url}/envoyer")->assertSessionHas('success');
    expect($report->fresh())->status->toBe('submitted')->refusal_reason->toBeNull();
});

test('without an active manager it goes straight to HR; a delegate decides for the manager; nobody their own', function () {
    $alone = User::factory()->create(['role' => Role::User]);
    $this->actingAs($alone)->put('/notes-de-frais/'.($direct = expenseReport($alone))->id.'/envoyer');
    expect($direct->fresh()->status)->toBe('manager_approved');

    // HR's own report needs another HR person.
    $own = expenseReport($this->hr, 'manager_approved');
    $this->actingAs($this->hr)->put("/notes-de-frais/{$own->id}/accepter")->assertForbidden();

    $delegate = User::factory()->create(['role' => Role::User]);
    ApprovalDelegation::create(['manager_id' => $this->manager->id, 'delegate_id' => $delegate->id, 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-30', 'created_by' => $this->manager->id]);
    $report = expenseReport($this->employee, 'submitted');
    $this->actingAs($delegate)->put("/notes-de-frais/{$report->id}/accepter")->assertSessionHas('success');

    // The manager left in the meantime: HR takes over.
    $stuck = expenseReport($this->employee, 'submitted');
    $this->manager->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($this->hr)->put("/notes-de-frais/{$stuck->id}/accepter")->assertSessionHas('success');
    expect($stuck->fresh()->status)->toBe('approved');
});

test('an approved report is paid back on the next payslip, untaxed, once only', function () {
    expenseReport($this->employee, 'submitted'); // not approved: left out
    $this->actingAs($this->paie)->post('/admin/payslips/prepare', ['month' => '2026-05'])->assertSessionHas('success');
    $before = Payslip::sole()->figures;
    $report = expenseReport($this->employee, 'approved', 300, 250);

    $run = PayrollRun::sole();
    $this->get('/admin/payslips?month=2026-05')->assertInertia(fn (Assert $page) => $page->where('expensesWaiting', 1));
    $this->put("/admin/payroll-runs/{$run->id}/recalculate")->assertSessionHas('success');

    $payslip = Payslip::sole();
    expect($payslip->figures)->toMatchArray(['reimbursements' => 250.0, 'net' => round($before['net'] + 250, 2)])
        // Money given back: no contributions, no tax, no payroll cost.
        ->and(collect($payslip->figures)->only(['gross', 'cnss', 'amo', 'ir', 'taxable', 'cost'])->all())->toEqual(collect($before)->only(['gross', 'cnss', 'amo', 'ir', 'taxable', 'cost'])->all())
        ->and($report->fresh()->payslip_id)->toBe($payslip->id);
    $this->get('/admin/payslips?month=2026-05')->assertInertia(fn (Assert $page) => $page->where('expensesWaiting', 0)->where('payslips.0.reimbursements', 250));

    // Recalculating or adjusting keeps it, once.
    $this->put("/admin/payroll-runs/{$run->id}/recalculate");
    $this->put("/admin/payslips/{$payslip->id}/inputs", ['unpaid_days' => 0, 'absent_days' => 0, 'overtime_hours' => ['25' => 0, '50' => 0, '100' => 0], 'bonuses' => [], 'advances' => []])->assertSessionHasNoErrors();
    expect($payslip->fresh()->figures['reimbursements'])->toEqual(250);

    // Another month prepared meanwhile does not pay it again.
    $this->post('/admin/payslips/prepare', ['month' => '2026-06']);
    expect(Payslip::latest('id')->first()->figures['reimbursements'])->toEqual(0);

    // On a payslip: HR can no longer go back on it or pay it another way.
    $this->actingAs($this->hr)->put("/notes-de-frais/{$report->id}/refuser", ['refusal_reason' => 'x'])->assertForbidden();
    $this->put("/admin/notes-de-frais/{$report->id}/rembourser", ['paid_on' => '2026-06-15'])->assertForbidden();

    expect($report->fresh()->summary()['status_label'])->toBe('Acceptée');
    $run->update(['status' => 'locked']);
    expect($report->fresh()->summary())->status_label->toBe('Remboursée')->payslip_month->toBe('2026-05');

    $this->actingAs($this->employee)->get("/bulletins/{$payslip->id}/pdf")->assertOk();
    $sheet = IOFactory::load(app(PayrollJournal::class)->toXlsx($run))->getSheet(0)->toArray();
    expect($sheet[4][array_search('Remboursements de frais', $sheet[3], true)])->toContain('250');
});

test('a report paid back outside payroll leaves the payslip alone', function () {
    $report = expenseReport($this->employee, 'approved');

    $this->actingAs($this->paie)->get('/admin/notes-de-frais')->assertInertia(fn (Assert $page) => $page->has('toPay', 1));
    $this->put("/admin/notes-de-frais/{$report->id}/rembourser", ['paid_on' => '2026-06-14'])->assertSessionHasNoErrors();
    $this->post('/admin/payslips/prepare', ['month' => '2026-05']);

    expect(Payslip::sole()->figures['reimbursements'])->toEqual(0)->and($report->fresh()->isPaid())->toBeTrue();
});

test('only HR changes the categories; past expenses keep their ceiling', function () {
    $this->actingAs($this->paie)->post('/admin/categories-de-frais', ['name' => 'Parking'])->assertForbidden();
    $this->actingAs($this->employee)->get('/admin/notes-de-frais')->assertForbidden();

    $this->actingAs($this->hr)->post('/admin/categories-de-frais', ['name' => 'Parking', 'ceiling' => 50])->assertSessionHasNoErrors();
    $this->post('/admin/categories-de-frais', ['name' => 'Parking'])->assertSessionHasErrors('name');
    $category = ExpenseCategory::where('name', 'Parking')->sole();
    expect(ExpenseCategory::count())->toBe(7);

    $item = expenseReport($this->employee)->items()->sole();
    $item->update(['expense_category_id' => $category->id, 'category' => 'Parking', 'ceiling' => 50]);
    $this->put("/admin/categories-de-frais/{$category->id}", ['name' => 'Stationnement', 'ceiling' => 80])->assertSessionHasNoErrors();
    $this->delete("/admin/categories-de-frais/{$category->id}");
    expect($item->fresh())->category->toBe('Parking')->ceiling->toBe(50.0);
});
