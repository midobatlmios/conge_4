<?php

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Department;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CallsApi;
use Tests\Concerns\TwoCompanies;

/*
 * A key opens its own company only (T7): with B's, nothing of A's in any list,
 * 404 on their records and the answer for an unknown number on their filters.
 */

uses(RefreshDatabase::class, TwoCompanies::class, CallsApi::class);

// Wednesday 10 June 2026.
beforeEach(function () {
    $this->travelTo('2026-06-10 09:00:00');

    /** A department, and someone in it with a leave today, a missed day yesterday and a deleted request. */
    $people = function (Company $company, string $name) {
        return app(CurrentCompany::class)->run($company, function () use ($company, $name) {
            CompanySetting::create(['name' => $name, 'address' => 'x', 'city' => 'Rabat', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-08']);
            $person = ($company->is($this->a->company) ? $this->a : $this->b)->employee;
            $department = Department::create(['name' => "Service {$name}"]);
            $person->update(['name' => "Employé {$name}", 'matricule' => "MAT-{$name}", 'department_id' => $department->id]);
            $leave = fn (string $day) => Demande::create([
                'user_id' => $person->id, 'date_demande' => '2026-06-01', 'date_debut' => $day, 'date_fin' => $day, 'type_conge' => 'annuel', 'etat' => 'acceptée',
            ]);
            [$kept, $deleted] = [$leave('2026-06-10'), $leave('2026-06-15')];
            $deleted->delete();

            return ['person' => $person->id, 'department' => $department->id, 'leave' => $kept->id, 'deleted' => $deleted->id, 'key' => $this->apiKey($company)];
        });
    };
    $this->ofA = $people($this->a->company, 'Atlas');
    $this->ofB = $people($this->b->company, 'Rif');
});

test('a list gives the people of the key’s company only', function (string $path) {
    // The same address, asked with each key.
    $this->api($this->ofA['key'], $path)->assertOk()->assertSee('Atlas')->assertDontSee('Rif');

    $answer = $this->api($this->ofB['key'], $path);
    $this->assertCannotSee($answer, 'Atlas', $this->a->admin->name, $this->a->hr->name);
    $answer->assertSee('Rif');
})->with(['/employees?status=all', '/leaves', '/absences?from=2026-06-09&to=2026-06-10', '/balances']);

test('page after page, B’s key never reaches A’s people', function () {
    foreach (['a' => $this->ofA, 'b' => $this->ofB] as $company => $of) {
        $ids = [];
        for ($path = '/employees?limit=1'; $path !== null; $path = $answer->json('next')) {
            $answer = $this->api($of['key'], $path)->assertOk();
            $ids[] = $answer->json('data.0.id');
        }
        $people = $this->{$company};
        expect($ids)->toEqualCanonicalizing([$people->admin->id, $people->hr->id, $people->employee->id]);
    }
});

test('deleted requests are announced to their own company', function () {
    expect($this->api($this->ofA['key'], '/leaves/deleted')->assertOk()->json('data.*.id'))->toBe([$this->ofA['deleted']])
        ->and($this->api($this->ofB['key'], '/leaves/deleted')->assertOk()->json('data.*.id'))->toBe([$this->ofB['deleted']]);
});

test('A’s records do not exist for B’s key', function () {
    foreach (["/employees/{$this->ofA['person']}", "/leaves/{$this->ofA['leave']}"] as $path) {
        $this->api($this->ofA['key'], $path)->assertOk();
        $this->api($this->ofB['key'], $path)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }
});

test('filtering on A’s person or department is refused like an unknown number', function () {
    foreach (['/leaves' => 'employee', '/absences' => 'employee', '/balances' => 'employee', '/absences?to=2026-06-11&' => 'department'] as $path => $filter) {
        $path .= str_contains($path, '?') ? '' : '?';
        $id = $this->ofA[$filter === 'employee' ? 'person' : 'department'];
        $this->api($this->ofA['key'], "{$path}{$filter}={$id}")->assertOk();

        $of = $this->api($this->ofB['key'], "{$path}{$filter}={$id}")->assertStatus(422)->json('error.fields');
        expect($of)->toHaveKeys([$filter])
            ->and($of)->toBe($this->api($this->ofB['key'], "{$path}{$filter}=999999")->assertStatus(422)->json('error.fields'));
    }
});
