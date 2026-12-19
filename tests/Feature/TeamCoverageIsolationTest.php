<?php

use App\Models\Demande;
use App\Models\Department;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00');
    // Company A: a department of 5 named "Logistique Atlas", 2 of them on leave on 23 June.
    app(CurrentCompany::class)->run($this->a->company, function () {
        $department = Department::create(['name' => 'Logistique Atlas']);
        $people = User::factory()->forCompany($this->a->company)->count(5)->create(['hire_date' => '2020-01-01', 'department_id' => $department->id]);
        foreach ($people->take(2) as $person) {
            Demande::create(['user_id' => $person->id, 'type_conge' => 'annuel', 'date_debut' => '2026-06-23', 'date_fin' => '2026-06-23', 'date_demande' => '2026-06-01', 'etat' => 'acceptée']);
        }
    });
});

test('company B\'s heatmap shows none of company A\'s departments or leave', function () {
    $a = $this->actingAs($this->a->hr)->get('/admin/couverture')->assertOk()->inertiaPage()['props']['coverage'];
    expect(collect($a['groups'])->firstWhere('name', 'Logistique Atlas')['peak'])->toEqual(40);

    $this->actingAs($this->b->hr);
    $b = $this->get('/admin/couverture')->assertOk()->inertiaPage()['props']['coverage'];
    expect(collect($b['groups'])->pluck('name'))->not->toContain('Logistique Atlas')
        ->and(collect($b['groups'])->max('peak'))->toEqual(0);
    $this->assertCannotSee($this->get('/admin/couverture'), 'Logistique Atlas');
});

test('the threshold belongs to one company', function () {
    $this->actingAs($this->a->hr)->put('/admin/couverture/seuil', ['coverage_threshold' => 50])->assertSessionHasNoErrors();

    $threshold = fn ($company) => app(CurrentCompany::class)->run($company, function () {
        app(LeaveRules::class)->flush();

        return LeaveRules::get('coverage_threshold');
    });

    expect($threshold($this->a->company))->toBe(50)
        ->and($threshold($this->b->company))->toBe(30);
});

test('company B\'s absence forecast counts none of company A\'s people or leave', function () {
    $june = fn ($hr) => collect($this->actingAs($hr)->get('/admin/couverture')->assertOk()->inertiaPage()['props']['forecast']['groups'])
        ->firstWhere('total', true)['months'][3];

    $a = $june($this->a->hr);
    $b = $june($this->b->hr);

    expect($a['planned']['booked'])->toEqual(2)        // A's two accepted days in June
        ->and($a['people'])->toBe(8)                    // A's 3 accounts + 5
        ->and($b['planned']['booked'])->toEqual(0)
        ->and($b['people'])->toBe(3);
});
