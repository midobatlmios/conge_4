<?php

use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 7.3: reports, receipts and categories stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    Storage::fake('uploads');
    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->category = ExpenseCategory::create(['name' => 'Catégorie de A', 'ceiling' => 99]);
        $this->report = ExpenseReport::create(['user_id' => $this->a->employee->id, 'title' => 'Note de A', 'status' => 'manager_approved', 'submitted_at' => now()]);
        Storage::disk('uploads')->put('companies/1/expenses/a.jpg', 'x');
        $this->item = $this->report->items()->create(['category' => 'Repas', 'spent_on' => '2026-06-10', 'amount' => 10, 'approved_amount' => 10, 'receipt_path' => 'companies/1/expenses/a.jpg', 'receipt_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);
    });
});

test('company B gets 404 on company A\'s report and receipt', function () {
    $this->actingAs($this->a->hr)->get("/notes-de-frais/{$this->report->id}")->assertOk();
    $this->get("/depenses/{$this->item->id}/justificatif")->assertOk();

    $this->assertNotFoundFor($this->b->admin, "/notes-de-frais/{$this->report->id}", "/depenses/{$this->item->id}/justificatif");
    $this->actingAs($this->b->admin)->put("/notes-de-frais/{$this->report->id}/accepter")->assertNotFound();
});

test('company B\'s lists show none of company A\'s reports or categories', function () {
    $texts = ['Note de A', 'Catégorie de A', $this->a->employee->name];
    $seen = json_encode($this->actingAs($this->a->hr)->get('/admin/notes-de-frais')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
    foreach ($texts as $text) {
        $this->assertStringContainsString($text, $seen);
    }

    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/notes-de-frais'), ...$texts);
    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/notes-de-frais'), 'Note de A');
});

test('company B cannot file an expense under company A\'s category', function () {
    $report = app(CurrentCompany::class)->run($this->b->company, fn () => ExpenseReport::create(['user_id' => $this->b->employee->id, 'title' => 'B', 'status' => 'draft']));

    $this->actingAs($this->b->employee)->post("/notes-de-frais/{$report->id}/depenses", [
        'expense_category_id' => $this->category->id, 'spent_on' => '2026-06-10', 'amount' => 5, 'receipt' => UploadedFile::fake()->image('b.jpg'),
    ])->assertSessionHasErrors('expense_category_id');
});
