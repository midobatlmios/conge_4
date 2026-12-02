<?php

use App\Models\Department;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.6: departments and sites belong to their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->actingAs($this->a->admin);
    $this->department = Department::create(['name' => 'Logistique Atlas']);
    $this->site = Site::create(['name' => 'Entrepôt Tanger Med', 'city' => 'Tanger']);
});

test('company B\'s lists and forms show none of company A\'s departments and sites', function () {
    $this->assertStringContainsString('Logistique Atlas', $this->get('/admin/departments')->getContent());

    $this->actingAs($this->b->admin);
    foreach (['/admin/departments', '/admin/sites', '/admin/users', '/organigramme'] as $url) {
        $this->assertCannotSee($this->get($url), 'Logistique Atlas', 'Entrepôt Tanger Med');
    }
});

test('company B cannot rename or delete company A\'s departments and sites', function () {
    $this->actingAs($this->b->admin);

    $this->put("/admin/departments/{$this->department->id}", ['name' => 'Piraté'])->assertNotFound();
    $this->delete("/admin/departments/{$this->department->id}")->assertNotFound();
    $this->put("/admin/sites/{$this->site->id}", ['name' => 'Piraté'])->assertNotFound();
    $this->delete("/admin/sites/{$this->site->id}")->assertNotFound();

    expect(Department::withoutGlobalScopes()->find($this->department->id)->name)->toBe('Logistique Atlas')
        ->and(Site::withoutGlobalScopes()->find($this->site->id)->name)->toBe('Entrepôt Tanger Med');
});

test('company B cannot put its employees in company A\'s department or site', function () {
    $employee = $this->b->employee;

    $this->actingAs($this->b->hr)->put("/admin/users/{$employee->id}", [
        'name' => $employee->name, 'email' => $employee->email, 'role' => 'user', 'hire_date' => '2024-01-08',
        'department_id' => $this->department->id, 'site_id' => $this->site->id,
    ])->assertSessionHasErrors(['department_id', 'site_id']);
});

test('names are unique within a company only', function () {
    $this->actingAs($this->b->admin);
    $this->post('/admin/departments', ['name' => 'Logistique Atlas'])->assertSessionHasNoErrors();
    $this->post('/admin/sites', ['name' => 'Entrepôt Tanger Med', 'city' => 'Tanger'])->assertSessionHasNoErrors();
    $this->post('/admin/departments', ['name' => 'Logistique Atlas'])->assertSessionHasErrors('name');

    expect(Department::withoutGlobalScopes()->where('name', 'Logistique Atlas')->pluck('company_id')->sort()->values()->all())
        ->toBe([$this->a->company->id, $this->b->company->id])
        ->and(Site::pluck('company_id')->all())->toBe([$this->b->company->id]);
});
