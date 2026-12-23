<?php

use App\Enums\Role;
use App\Models\Demande;
use App\Models\Department;
use App\Models\Departure;
use App\Models\ShiftChange;
use App\Models\User;
use App\Services\Analytics\TeamCoverage;
use App\Services\HrIndicators;
use App\Services\PersonalDataExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PlansShifts;

/* 7.10: the other pages that follow each person's own working days. */

uses(RefreshDatabase::class, PlansShifts::class);

// Wednesday 3 June 2026. Amina's team works from Monday to Saturday (2×8), Bilal has no team.
beforeEach(function () {
    $this->travelTo('2026-06-03 09:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr, 'hire_date' => '2020-01-01']);
    $workshop = Department::create(['name' => 'Atelier']);
    [$this->amina, $this->bilal] = collect(['Amina', 'Bilal'])->map(fn (string $name) => User::factory()->create([
        'name' => $name, 'role' => Role::User, 'department_id' => $workshop->id, 'hire_date' => '2020-01-01',
    ]))->all();
    $this->team = $this->plan($this->amina, $this->twoShifts());
});

test('leave forms: HR gets the working days of the employee chosen, each employee their own', function () {
    $this->actingAs($this->hr)->getJson("/demandes/calendrier/{$this->amina->id}")->assertOk()
        ->assertJsonPath('planning.cycles.0.days', '11111101111110');
    $this->getJson("/demandes/calendrier/{$this->bilal->id}")->assertOk()->assertJsonPath('planning', null);

    $this->actingAs($this->bilal)->getJson("/demandes/calendrier/{$this->amina->id}")->assertForbidden();
    $this->get('/demandes')->assertInertia(fn (Assert $page) => $page->where('leaveRules.planning', null));
    $this->actingAs($this->amina)->get('/demandes')->assertInertia(fn (Assert $page) => $page->where('leaveRules.planning.cycles.0.days', '11111101111110'));
});

test('the menu shows « Planning » once a company plans its shifts', function () {
    $this->actingAs($this->bilal)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('plansShifts', true));

    $this->team->periods()->get()->each->delete();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('plansShifts', false));
});

test('team coverage counts someone on the days they are to work, Saturdays included', function () {
    User::factory()->count(4)->create(['department_id' => $this->bilal->department_id, 'hire_date' => '2020-01-01'])
        ->each(fn (User $colleague) => $this->team->join($colleague, '2026-06-01'));
    Demande::create(['user_id' => $this->amina->id, 'type_conge' => 'annuel', 'date_debut' => '2026-06-12', 'date_fin' => '2026-06-13', 'date_demande' => '2026-06-01', 'etat' => 'acceptée']);

    $heatmap = app(TeamCoverage::class)->heatmap();
    $cells = collect($heatmap['groups'])->firstWhere('name', 'Atelier')['cells'];
    $on = fn (string $date) => $cells[array_search($date, $heatmap['days'], true)];

    // Friday: the five of the team and Bilal. Saturday: the team only. Nobody on Sunday.
    expect($on('2026-06-12'))->toMatchArray(['total' => 6, 'accepted' => 1.0])
        ->and($on('2026-06-13'))->toMatchArray(['total' => 5, 'accepted' => 1.0, 'share' => 20.0])
        ->and($heatmap['days'])->not->toContain('2026-06-14');
});

test('indicators compare absences with the days each person was to work', function () {
    $this->travelTo('2026-07-01 09:00:00');
    Demande::create(['user_id' => $this->amina->id, 'type_conge' => 'maladie', 'date_debut' => '2026-06-08', 'date_fin' => '2026-06-14', 'date_demande' => '2026-06-08', 'etat' => 'acceptée']);

    // June 2026: 26 days from Monday to Saturday, 22 from Monday to Friday.
    $june = app(HrIndicators::class)->compute(2026, $this->amina->department_id)['months'][5];
    expect($june['theoretical_days'])->toBe(26 + 22)->and($june['sick_days'])->toEqual(6);
});

test('someone who leaves the company leaves their team, and nothing stays planned for them', function () {
    foreach (['2026-06-10', '2026-06-22'] as $date) {
        ShiftChange::create(['user_id' => $this->amina->id, 'date' => $date, 'shift' => null]);
    }
    Departure::create(['user_id' => $this->amina->id, 'reason' => 'demission', 'notified_on' => '2026-06-01', 'last_day' => '2026-06-15', 'notice_days' => 0, 'notice_worked' => true, 'created_by' => $this->hr->id]);

    $this->travelTo('2026-06-16 01:00:00');
    $this->artisan('departures:close')->assertSuccessful();

    expect($this->amina->workTeams()->sole()->ends_on->toDateString())->toBe('2026-06-15')
        ->and($this->amina->shiftChanges()->get()->map(fn (ShiftChange $change) => $change->date->toDateString())->all())->toBe(['2026-06-10']);
});

test('the employee\'s file shows their team, and their personal data their planning', function () {
    $this->actingAs($this->hr)->get("/admin/users/{$this->amina->id}")->assertInertia(fn (Assert $page) => $page
        ->where('workTeam.name', $this->team->name)->where('workTeam.cycle', '2×8'));
    $this->get("/admin/users/{$this->bilal->id}")->assertInertia(fn (Assert $page) => $page->where('workTeam', null));

    ShiftChange::create(['user_id' => $this->amina->id, 'date' => '2026-06-05', 'shift' => null, 'reason' => 'Échange']);
    $data = app(PersonalDataExport::class)->data($this->amina->fresh());
    expect($data['equipes'][0]['equipe'])->toBe($this->team->name)
        ->and($data['changements_de_planning'][0])->toMatchArray(['horaire' => 'Repos', 'motif' => 'Échange']);
});
