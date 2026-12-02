<?php

use App\Models\Company;
use App\Models\Holiday;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.7: each company has its own public holidays. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->actingAs($this->a->hr)
        ->post('/admin/holidays', ['name' => 'Moussem de Tan-Tan', 'date' => '2026-06-10', 'recurring' => false])
        ->assertSessionHasNoErrors();
    $this->holiday = Holiday::where('name', 'Moussem de Tan-Tan')->sole();
});

test('a new company starts with the national holidays', function () {
    $names = app(CurrentCompany::class)->run($this->b->company, fn () => Holiday::pluck('name')->all());

    expect($names)->toHaveCount(count(Holiday::NATIONAL))
        ->toContain('Fête du Travail', 'Marche Verte')
        ->not->toContain('Moussem de Tan-Tan')
        ->and(app(CurrentCompany::class)->run($this->b->company, fn () => Holiday::keys()))->toContain('05-01', '11-18');
});

test('company B\'s holiday list and day counts ignore company A\'s holidays', function () {
    $this->assertStringContainsString('Moussem de Tan-Tan', $this->get('/admin/holidays')->getContent());
    expect($this->get('/dashboard')->inertiaPage()['props']['leaveRules']['holidays'])->toContain('2026-06-10');

    $this->actingAs($this->b->hr);
    $this->assertCannotSee($this->get('/admin/holidays'), 'Moussem de Tan-Tan');
    expect($this->get('/dashboard')->inertiaPage()['props']['leaveRules']['holidays'])->not->toContain('2026-06-10');
});

test('company B cannot change or delete company A\'s holidays', function () {
    $this->actingAs($this->b->hr);

    $this->put("/admin/holidays/{$this->holiday->id}", ['name' => 'Piraté', 'date' => '2026-06-11', 'recurring' => false])->assertNotFound();
    $this->delete("/admin/holidays/{$this->holiday->id}")->assertNotFound();

    expect(Holiday::withoutGlobalScopes()->find($this->holiday->id)->name)->toBe('Moussem de Tan-Tan');
});

test('the same day can be a holiday in both companies', function () {
    $this->actingAs($this->b->hr)
        ->post('/admin/holidays', ['name' => 'Moussem de Tan-Tan', 'date' => '2026-06-10', 'recurring' => false])
        ->assertSessionHasNoErrors();

    expect(Holiday::withoutGlobalScopes()->where('name', 'Moussem de Tan-Tan')->count())->toBe(2)
        ->and(Company::count())->toBe(2);
});
