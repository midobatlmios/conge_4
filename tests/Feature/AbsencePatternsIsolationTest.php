<?php

use App\Models\Demande;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00');
    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->a->employee->forceFill(['name' => 'Karim Atlas'])->save();
        Demande::create([
            'user_id' => $this->a->employee->id, 'type_conge' => 'maladie', 'date_debut' => '2026-03-10', 'date_fin' => '2026-03-10',
            'date_demande' => '2026-03-10', 'etat' => 'acceptée',
        ]);
    });
});

test('company B\'s absence patterns show none of company A\'s people or stops', function () {
    $a = $this->actingAs($this->a->hr)->get('/admin/absences-repetees')->assertOk()->inertiaPage()['props']['patterns'];
    expect(collect($a['rows'])->pluck('name'))->toContain('Karim Atlas')
        ->and($a['summary']['stops'])->toBe(1);

    $this->actingAs($this->b->hr);
    $b = $this->get('/admin/absences-repetees')->assertOk()->inertiaPage()['props']['patterns'];
    expect($b['rows'])->toBe([])
        ->and($b['summary']['stops'])->toBe(0);
    $this->assertCannotSee($this->get('/admin/absences-repetees'), 'Karim Atlas');

    // Opening one of A's employees from B: not found.
    $this->get('/admin/absences-repetees?employee='.$this->a->employee->id)->assertNotFound();
});
