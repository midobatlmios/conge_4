<?php

use App\Models\CareerChange;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.12: personal data, contracts, career changes and documents stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake(EmployeeDocument::DISK);
    $employee = $this->a->employee;
    $employee->forceFill(['hire_date' => '2020-01-01', 'matricule' => 'M001'])->save();
    $this->actingAs($this->a->hr);

    $this->put("/admin/users/{$employee->id}/personal-data", ['gender' => 'femme', 'birth_date' => '1990-05-12', 'cin' => 'AB123456'])->assertSessionHasNoErrors();
    $this->post("/admin/users/{$employee->id}/contracts", ['type' => 'cdi', 'category' => 'employe', 'start_date' => '2020-01-01'])->assertSessionHasNoErrors();
    $this->post("/admin/users/{$employee->id}/career-changes", ['kind' => 'promotion', 'effective_date' => '2026-06-01', 'job_title' => 'Cheffe de quai Atlas'])->assertSessionHasNoErrors();
    $this->post("/admin/users/{$employee->id}/documents", ['category' => 'contrat', 'file' => UploadedFile::fake()->create('contrat-atlas.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();

    $this->contract = EmploymentContract::sole();
    $this->change = CareerChange::sole();
    $this->document = EmployeeDocument::sole();
});

test('every part of the record carries its company', function () {
    $companies = [EmployeeProfile::sole()->company_id, $this->contract->company_id, $this->change->company_id, $this->document->company_id];

    expect(array_unique($companies))->toBe([$this->a->company->id]);
});

test('company B gets 404 on company A\'s record, document and data export', function () {
    $this->get("/employee-documents/{$this->document->id}")->assertOk();

    foreach ([$this->b->admin, $this->b->hr] as $user) {
        $this->assertNotFoundFor($user, "/admin/users/{$this->a->employee->id}", "/employee-documents/{$this->document->id}");
    }
    $this->assertNotFoundFor($this->b->employee, "/employee-documents/{$this->document->id}");
});

test('company B cannot change or delete any part of company A\'s record', function () {
    $this->actingAs($this->b->hr);

    $this->put("/admin/contracts/{$this->contract->id}", ['type' => 'cdd', 'category' => 'employe', 'start_date' => '2020-01-01', 'end_date' => '2020-12-31'])->assertNotFound();
    $this->delete("/admin/contracts/{$this->contract->id}")->assertNotFound();
    $this->delete("/admin/career-changes/{$this->change->id}")->assertNotFound();
    $this->delete("/admin/employee-documents/{$this->document->id}")->assertNotFound();

    expect(EmploymentContract::withoutGlobalScopes()->find($this->contract->id)->type->value)->toBe('cdi')
        ->and(CareerChange::withoutGlobalScopes()->find($this->change->id))->not->toBeNull()
        ->and(EmployeeDocument::withoutGlobalScopes()->find($this->document->id))->not->toBeNull();
});

test('company B\'s own pages show nothing of company A\'s records', function () {
    $record = json_encode($this->get("/admin/users/{$this->a->employee->id}")->inertiaPage()['props'], JSON_UNESCAPED_UNICODE);
    $this->assertStringContainsString('contrat-atlas.pdf', $record);
    $this->assertStringContainsString('Cheffe de quai Atlas', $record);

    $this->actingAs($this->b->hr);

    foreach (['/admin/users', '/organigramme', '/dashboard'] as $url) {
        $this->assertCannotSee($this->get($url), 'Cheffe de quai Atlas', 'contrat-atlas.pdf', $this->a->employee->name);
    }
});

test('the CIN and the matricule are unique within a company only', function () {
    $employeeB = $this->b->employee;
    $this->actingAs($this->b->hr);

    // The same person may also work at B, under B's own matricule M001.
    $this->put("/admin/users/{$employeeB->id}/personal-data", ['gender' => 'femme', 'birth_date' => '1990-05-12', 'cin' => 'AB123456'])->assertSessionHasNoErrors();
    $this->put("/admin/users/{$employeeB->id}", [
        'name' => $employeeB->name, 'email' => $employeeB->email, 'role' => 'user', 'hire_date' => '2024-01-08', 'matricule' => 'M001',
    ])->assertSessionHasNoErrors();

    // Inside one company they stay unique.
    $other = User::factory()->forCompany($this->b->company)->create();
    $this->put("/admin/users/{$other->id}/personal-data", ['cin' => 'AB123456'])->assertSessionHasErrors('cin');
    $this->put("/admin/users/{$other->id}", ['name' => $other->name, 'email' => $other->email, 'role' => 'user', 'hire_date' => '2024-01-08', 'matricule' => 'M001'])
        ->assertSessionHasErrors('matricule');
});

test('an import by company B refuses an e-mail used in company A, without naming it', function () {
    $workbook = new PhpOffice\PhpSpreadsheet\Spreadsheet;
    $workbook->getActiveSheet()->fromArray([['Nom complet', 'E-mail professionnel', "Date d'embauche"], ['Copie', $this->a->employee->email, '08/01/2024']]);
    $path = tempnam(sys_get_temp_dir(), 'import').'.xlsx';
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save($path);

    $this->actingAs($this->b->hr);
    $result = json_encode(app(App\Services\EmployeeImport::class)->check($path, $this->b->hr), JSON_UNESCAPED_UNICODE);

    expect($result)->toContain('Cet e-mail est déjà utilisé par un autre compte.')
        ->not->toContain($this->a->employee->name)
        ->not->toContain($this->a->company->name);
});
