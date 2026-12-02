<?php

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.26: the welcome checklist on a new company's dashboard. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** @return array<string, bool>|null The checklist $user sees: done per step, or null. */
function checklistOf(User $user): ?array
{
    $setup = test()->actingAs($user)->get('/dashboard')->assertOk()->inertiaPage()['props']['setup'];

    return $setup === null ? null : collect($setup)->pluck('done', 'key')->all();
}

test('a new company\'s Admin and RH see its first steps, ticked from the data', function () {
    // Company B is new; it already has more people than its Admin.
    expect(checklistOf($this->b->admin))->toBe([
        'brand' => false, 'departments' => false, 'schedule' => false, 'employees' => true, 'invitations' => false,
    ])->and(checklistOf($this->b->hr))->not->toBeNull();

    app(CurrentCompany::class)->run($this->b->company, function () {
        Department::create(['name' => 'Atelier']);
        CompanySetting::create(['name' => 'Société B', 'brand_color' => '#0F7B3F']);
    });

    expect(checklistOf($this->b->admin))->toMatchArray(['brand' => true, 'departments' => true, 'schedule' => false]);
});

test('the checklist disappears once every step is done', function () {
    app(CurrentCompany::class)->run($this->b->company, function () {
        Department::create(['name' => 'Atelier']);
        CompanySetting::create(['name' => 'Société B', 'brand_color' => '#0F7B3F', 'attendance_started_on' => '2026-12-01']);
        $this->b->employee->forceFill(['invited_at' => now()])->save();
    });

    expect(checklistOf($this->b->admin))->toBeNull();
});

test('dismissing hides it for the whole company, and only that company', function () {
    $other = Company::create(['name' => 'Société C', 'slug' => 'societe-c']);

    $this->actingAs($this->b->hr)->post('/admin/premiers-pas/masquer')->assertRedirect();

    expect(checklistOf($this->b->admin))->toBeNull()
        ->and($other->fresh()->setup_dismissed_at)->toBeNull();
});

test('employees never see it, nor companies that existed before', function () {
    expect(checklistOf($this->b->employee))->toBeNull()
        ->and(checklistOf($this->a->admin))->toBeNull();

    $this->actingAs($this->b->employee)->post('/admin/premiers-pas/masquer')->assertForbidden();
    expect($this->b->company->fresh()->setup_dismissed_at)->toBeNull();
});

test('each step opens the page where it is done', function () {
    $this->actingAs($this->b->admin);
    $setup = $this->get('/dashboard')->inertiaPage()['props']['setup'];

    foreach ($setup as $step) {
        $this->get($step['href'])->assertOk();
    }
});
