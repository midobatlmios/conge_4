<?php

use App\Enums\Role;
use App\Models\Demande;
use App\Models\Department;
use App\Models\User;
use App\Services\Analytics\TeamCoverage;
use App\Support\LeaveRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Monday 15 June 2026; threshold 30 % (the default).
beforeEach(function () {
    $this->travelTo('2026-06-15 10:00');
    $this->manager = User::factory()->create(['role' => Role::User, 'hire_date' => '2020-01-01']);
    $this->team = coverageDepartment('Logistique', 5, $this->manager);
});

/** @return Collection<int, User> */
function coverageDepartment(string $name, int $size, ?User $manager = null): Collection
{
    $department = Department::create(['name' => $name]);

    return User::factory()->count($size)->create([
        'role' => Role::User, 'hire_date' => '2020-01-01', 'department_id' => $department->id, 'manager_id' => $manager?->id,
    ]);
}

function coverageLeave(User $user, string $start, string $end, string $etat = 'acceptée', array $extra = []): Demande
{
    return Demande::create([
        'user_id' => $user->id, 'type_conge' => 'annuel', 'date_debut' => $start, 'date_fin' => $end,
        'date_demande' => '2026-06-01', 'etat' => $etat, ...$extra,
    ]);
}

function coverageGroup(string $name): array
{
    return collect(app(TeamCoverage::class)->heatmap()['groups'])->firstWhere('name', $name);
}

test('heatmap: share away per working day, accepted and pending leave, half days count half', function () {
    coverageLeave($this->team[0], '2026-06-22', '2026-06-22');
    coverageLeave($this->team[1], '2026-06-22', '2026-06-23', 'en attente');
    coverageLeave($this->team[2], '2026-06-23', '2026-06-23', 'acceptée', ['end_half' => true]);
    coverageLeave($this->team[3], '2026-06-22', '2026-06-22', 'refusée');

    $data = app(TeamCoverage::class)->heatmap();
    $monday = array_search('2026-06-22', $data['days'], true);
    $group = coverageGroup('Logistique');

    expect($data['days'][0])->toBe('2026-06-15')
        ->and($data['days'])->not->toContain('2026-06-20')                 // Saturday
        ->and(end($data['days']))->toBe('2026-09-14')
        ->and($data['threshold'])->toBe(30)
        ->and($group['cells'][$monday])->toMatchArray(['total' => 5, 'accepted' => 1.0, 'pending' => 1.0, 'share' => 40.0])
        ->and($group['cells'][$monday + 1])->toMatchArray(['accepted' => 0.5, 'pending' => 1.0, 'share' => 30.0])
        ->and($group['peak'])->toEqual(40)
        ->and($group['days_over'])->toBe(1);                                // 30 % is not above 30 %
});

test('departments under 5 people are merged into « Autres »', function () {
    coverageDepartment('Direction', 2);

    $names = collect(app(TeamCoverage::class)->heatmap()['groups'])->pluck('name');

    expect($names)->toContain('Logistique')->toContain('Autres')->not->toContain('Direction');
});

test('warning: accepted leave plus the request, on its worst day, above the threshold only', function () {
    coverageLeave($this->team[0], '2026-06-23', '2026-06-23');
    coverageLeave($this->team[2], '2026-06-23', '2026-06-23', 'en attente');    // other pending requests do not count
    $crossing = coverageLeave($this->team[1], '2026-06-22', '2026-06-23', 'en attente');
    $fine = coverageLeave($this->team[3], '2026-06-25', '2026-06-25', 'en attente');
    $decided = coverageLeave($this->team[4], '2026-06-29', '2026-06-29');   // already accepted: no warning

    $warnings = app(TeamCoverage::class)->warnings(Demande::all());

    expect($warnings[$crossing->id])->toMatchArray([
        'date' => '2026-06-23', 'away' => 2.0, 'total' => 5, 'share' => 40.0, 'threshold' => 30, 'department' => 'Logistique',
    ])
        ->and($warnings[$fine->id])->toBeNull()
        ->and($warnings)->not->toHaveKey($decided->id);

    // A higher threshold for this company: no warning.
    app(\App\Support\CurrentCompany::class)->get()->forceFill(['leave_settings' => ['coverage_threshold' => 40]])->save();
    app(LeaveRules::class)->flush();
    expect(app(TeamCoverage::class)->warnings(Demande::all())[$crossing->id])->toBeNull();
});

test('the manager sees the warning on « Mon équipe »; HR sees it in the requests list', function () {
    coverageLeave($this->team[0], '2026-06-23', '2026-06-23');
    $request = coverageLeave($this->team[1], '2026-06-23', '2026-06-23', 'en attente');

    $this->actingAs($this->manager)->get('/equipe')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('requests.0.id', $request->id)
            ->where('requests.0.coverage_warning.share', 40));

    $hr = User::factory()->create(['role' => Role::Hr]);
    $rows = collect($this->actingAs($hr)->get('/demandes')->assertOk()->inertiaPage()['props']['demandes']);
    expect($rows->firstWhere('id', $request->id)['coverage_warning']['date'])->toBe('2026-06-23');

    // Employees do not get the warning on their own list.
    $own = collect($this->actingAs($this->team[1])->get('/demandes')->inertiaPage()['props']['demandes']);
    expect($own->firstWhere('id', $request->id))->not->toHaveKey('coverage_warning');
});

test('Admin and RH see the heatmap and set the threshold; Paie and employees do not', function () {
    foreach ([Role::Admin, Role::Hr] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/couverture')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Coverage')->where('coverage.threshold', 30));
    }
    foreach ([Role::Payroll, Role::User] as $role) {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get('/admin/couverture')->assertForbidden();
        $this->actingAs($user)->put('/admin/couverture/seuil', ['coverage_threshold' => 50])->assertForbidden();
    }

    $hr = User::factory()->create(['role' => Role::Hr]);
    $this->actingAs($hr)->put('/admin/couverture/seuil', ['coverage_threshold' => 3])->assertSessionHasErrors('coverage_threshold');
    $this->actingAs($hr)->put('/admin/couverture/seuil', ['coverage_threshold' => 45])->assertSessionHasNoErrors();

    app(LeaveRules::class)->flush();
    expect(LeaveRules::get('coverage_threshold'))->toBe(45);
});
