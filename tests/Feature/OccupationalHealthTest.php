<?php

use App\Enums\Role;
use App\Models\Demande;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\MedicalVisit;
use App\Models\User;
use App\Models\WorkAccident;
use App\Notifications\AppNotice;
use App\Notifications\HrDailySummary;
use App\Services\HrTodo;
use App\Services\OccupationalHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.7: medical visits due (art. 327) and accident declarations (loi 18-12) with their reminders. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr, 'hire_date' => '2015-01-01']);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Karim Alaoui', 'hire_date' => '2020-01-01']);
});

function visit(User $user, string $doneOn, array $data = []): MedicalVisit
{
    return MedicalVisit::create(['user_id' => $user->id, 'kind' => 'periodique', 'done_on' => $doneOn, 'result' => 'apte', ...$data]);
}

function accident(User $user, array $data = []): WorkAccident
{
    return WorkAccident::create(['user_id' => $user->id, 'kind' => 'travail', 'occurred_at' => '2026-06-12 09:00', 'place' => 'Entrepôt', 'circumstances' => 'Chute', 'reported_on' => '2026-06-12', ...$data]);
}

test('a new employee is seen before the end of the trial period; someone hired long ago is listed apart', function () {
    $new = User::factory()->create(['hire_date' => '2026-05-01']);
    EmploymentContract::create(['user_id' => $new->id, 'type' => 'cdi', 'start_date' => '2026-05-01', 'trial_end' => '2026-07-10']);
    $health = app(OccupationalHealth::class);

    expect($health->forEmployee($new))->toMatchArray(['kind' => 'embauche', 'due_on' => '2026-07-10', 'overdue' => false])
        ->and(array_column($health->due(), 'user_id'))->toBe([$new->id])
        ->and(array_column($health->unknown(), 'user_id'))->toEqualCanonicalizing([$this->hr->id, $this->employee->id]);
});

test('the periodic visit comes 12 months after the last, 6 under 18, or on the doctor\'s date', function () {
    $minor = User::factory()->create(['hire_date' => '2025-09-01']);
    EmployeeProfile::forceCreate(['user_id' => $minor->id, 'birth_date' => '2009-01-01']);
    $followed = User::factory()->create(['hire_date' => '2019-01-01']);
    visit($this->employee, '2025-07-01');
    visit($minor, '2026-01-05');
    visit($followed, '2026-05-01', ['next_due_on' => '2026-06-20']);
    $due = fn (User $user) => app(OccupationalHealth::class)->forEmployee($user)['due_on'];

    expect($due($this->employee))->toBe('2026-07-01')
        ->and($due($minor))->toBe('2026-07-05')
        ->and($due($followed))->toBe('2026-06-20')
        // Within 30 days, the earliest first.
        ->and(array_column(app(OccupationalHealth::class)->due(), 'user_id'))->toBe([$followed->id, $this->employee->id, $minor->id]);
});

test('a return visit follows more than 3 weeks of sickness, extensions included, until it is done', function () {
    visit($this->employee, '2026-01-10');
    $sick = fn (string $from, string $to) => Demande::create(['user_id' => $this->employee->id, 'date_demande' => $from, 'date_debut' => $from, 'date_fin' => $to, 'type_conge' => 'maladie', 'etat' => 'acceptée']);
    $next = fn () => app(OccupationalHealth::class)->forEmployee($this->employee);

    $sick('2026-05-18', '2026-05-29'); // 12 days
    expect($next()['kind'])->toBe('periodique');
    $sick('2026-06-01', '2026-06-12'); // after the weekend: 26 days in all
    expect($next())->toMatchArray(['kind' => 'reprise', 'due_on' => '2026-06-13', 'overdue' => true]);

    visit($this->employee, '2026-06-15', ['kind' => 'reprise']);
    expect($next())->toMatchArray(['kind' => 'periodique', 'due_on' => '2027-06-15']);
});

test('HR books a visit (the employee is told), then records the fitness result', function () {
    Notification::fake();
    $this->actingAs($this->hr)->post('/admin/visites-medicales', ['user_id' => $this->employee->id, 'kind' => 'periodique'])->assertSessionHasErrors('planned_on');
    $this->post('/admin/visites-medicales', ['user_id' => $this->employee->id, 'kind' => 'periodique', 'planned_on' => '2026-06-20', 'result' => 'apte'])->assertSessionHasNoErrors();
    $visit = MedicalVisit::sole();
    expect($visit->result)->toBeNull();
    Notification::assertSentTo($this->employee, AppNotice::class);

    $this->travelTo('2026-06-20 10:00:00');
    $done = ['kind' => 'periodique', 'planned_on' => '2026-06-20', 'done_on' => '2026-06-20'];
    $this->put("/admin/visites-medicales/{$visit->id}", $done)->assertSessionHasErrors('result');
    $this->put("/admin/visites-medicales/{$visit->id}", $done + ['result' => 'apte_reserves', 'restrictions' => 'Pas de port de charges'])->assertSessionHasNoErrors();
    expect($visit->fresh()->next_due_on->toDateString())->toBe('2027-06-20')
        ->and(DB::table('medical_visits')->value('restrictions'))->not->toContain('charges');
    Notification::assertSentToTimes($this->employee, AppNotice::class, 1);
});

test('each declaration has its deadline: 5 days for the insurer, 5 more for the administration, 48 h for a certificate', function () {
    $accident = accident($this->employee);
    $steps = fn () => collect($accident->fresh()->steps())->keyBy('key');

    expect($steps()['insurer'])->toMatchArray(['due_on' => '2026-06-17', 'overdue' => false])
        ->and($steps()['labour']['due_on'])->toBeNull()
        ->and($steps()['certificate']['due_on'])->toBeNull();

    $accident->update(['insurer_declared_on' => '2026-06-18', 'certificate_received_on' => '2026-06-12']);
    $this->travelTo('2026-06-19 10:00:00');
    expect($steps()['insurer'])->toMatchArray(['late' => true, 'overdue' => false])
        ->and($steps()['labour']['due_on'])->toBe('2026-06-23')
        ->and($steps()['certificate'])->toMatchArray(['due_on' => '2026-06-14', 'overdue' => true]);
});

test('an accident the employer hears about after 48 hours is flagged', function () {
    expect(accident($this->employee, ['reported_on' => '2026-06-14'])->reportedLate())->toBeFalse()
        ->and(accident($this->employee, ['reported_on' => '2026-06-15'])->reportedLate())->toBeTrue();
});

test('HR is reminded every working morning until the accident is declared', function () {
    Notification::fake();
    accident($this->employee);
    $items = fn () => collect(app(HrTodo::class)->administration($this->hr))->where('group', 'Accidents du travail')->values();
    expect($items())->toHaveCount(1)
        ->and($items()[0])->toMatchArray(['due_on' => '2026-06-17', 'overdue' => false]);

    $this->artisan('reminders:send')->assertSuccessful();
    Notification::assertSentTo($this->hr, HrDailySummary::class, fn (HrDailySummary $summary) => str_contains(
        json_encode($summary->toMail($this->hr)->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        "Karim Alaoui : déclarer l'accident du 12/06/2026 à l'assureur, avant le 17/06/2026",
    ));

    WorkAccident::sole()->update(['insurer_declared_on' => '2026-06-15', 'labour_declared_on' => '2026-06-15']);
    expect($items())->toHaveCount(0);
});

test('dates before the accident are refused', function () {
    $this->actingAs($this->hr)->post('/admin/accidents-travail', [
        'user_id' => $this->employee->id, 'kind' => 'trajet', 'occurred_at' => '2026-06-12T17:40', 'place' => 'Route', 'circumstances' => 'x', 'reported_on' => '2026-06-11',
    ])->assertSessionHasErrors('reported_on');
    $this->post('/admin/accidents-travail', [
        'user_id' => $this->employee->id, 'kind' => 'trajet', 'occurred_at' => '2026-06-12T17:40', 'place' => 'Route', 'circumstances' => 'x', 'reported_on' => '2026-06-12',
    ])->assertSessionHasNoErrors();
});

test('health data is for Admin and RH only, never one\'s own', function () {
    $payroll = User::factory()->create(['role' => Role::Payroll]);
    accident($this->hr);
    accident($this->employee);

    foreach ([$payroll, $this->employee] as $outsider) {
        $this->actingAs($outsider)->get('/admin/sante-travail')->assertForbidden();
    }
    $this->actingAs($this->hr)->get('/admin/sante-travail')
        ->assertInertia(fn (Assert $page) => $page->has('accidents', 1)->where('accidents.0.name', 'Karim Alaoui'));
    $this->post('/admin/visites-medicales', ['user_id' => $this->hr->id, 'kind' => 'periodique', 'planned_on' => '2026-06-20'])->assertForbidden();
});
