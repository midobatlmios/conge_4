<?php

use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\Analytics\AbsencePatterns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Monday 15 June 2026: the window runs from Tuesday 17 June 2025.
beforeEach(fn () => $this->travelTo('2026-06-15 10:00'));

function absentee(array $attributes = []): User
{
    return User::factory()->create(['role' => Role::User, 'hire_date' => '2020-01-01', ...$attributes]);
}

function sickLeave(User $user, string $start, string $end, string $etat = 'acceptée', array $extra = []): Demande
{
    return Demande::create([
        'user_id' => $user->id, 'type_conge' => 'maladie', 'date_debut' => $start, 'date_fin' => $end,
        'date_demande' => $start, 'etat' => $etat, ...$extra,
    ]);
}

function patternRow(User $user): ?array
{
    return collect(app(AbsencePatterns::class)->compute()['rows'])->firstWhere('id', $user->id);
}

test('Bradford factor: stops² × days; a weekend does not break a stop', function () {
    $user = absentee();
    sickLeave($user, '2026-02-02', '2026-02-02');   // Monday: next to the weekend
    sickLeave($user, '2026-03-10', '2026-03-10');   // Tuesday
    sickLeave($user, '2026-04-15', '2026-04-15');   // Wednesday
    sickLeave($user, '2026-05-29', '2026-05-29');   // Friday…
    sickLeave($user, '2026-06-01', '2026-06-01');   // …and Monday: one stop over the weekend

    $row = patternRow($user);

    expect($row['stops'])->toBe(4)
        ->and($row['days'])->toEqual(5)
        ->and($row['score'])->toEqual(80)              // 4² × 5
        ->and($row['short'])->toBe(4)
        ->and($row['short_next_to_rest'])->toBe(2)     // the Monday, and Friday + Monday
        ->and($row['last'])->toBe('2026-06-01');

    $stops = app(AbsencePatterns::class)->stopsOf($user);
    expect($stops)->toHaveCount(4)
        ->and($stops[3])->toMatchArray(['start' => '2026-05-29', 'end' => '2026-06-01', 'days' => 2.0, 'next_to_rest' => true])
        ->and($stops[1]['next_to_rest'])->toBeFalse();
});

test('one long stop weighs less than many short ones', function () {
    $long = absentee();
    sickLeave($long, '2026-03-02', '2026-03-05');     // Mon–Thu: 1 stop, 4 days
    $short = absentee();
    foreach (['2026-03-03', '2026-03-17', '2026-04-07', '2026-04-21'] as $day) {
        sickLeave($short, $day, $day);                  // Tuesdays: 4 stops, 4 days
    }

    expect(patternRow($long)['score'])->toEqual(4)
        ->and(patternRow($short)['score'])->toEqual(64)
        ->and(app(AbsencePatterns::class)->compute()['rows'][0]['id'])->toBe($short->id);
});

test('a stop over the year end counts once; public holidays inside it are not absence days', function () {
    $this->travelTo('2027-01-20 10:00');
    $user = absentee();
    sickLeave($user, '2026-12-30', '2027-01-05');     // Wed 30, Thu 31, (Fri 1 Jan holiday), Mon 4, Tue 5

    expect(patternRow($user))->toMatchArray(['stops' => 1, 'days' => 4.0, 'score' => 4.0, 'short' => 0]);
});

test('only the part of a stop inside the 52 weeks counts', function () {
    $user = absentee();
    sickLeave($user, '2025-06-16', '2025-06-18');     // Monday 16 is before the window

    expect(patternRow($user))->toMatchArray(['stops' => 1, 'days' => 2.0]);
});

test('half days count half; refused, cancelled and other leave types do not count', function () {
    $user = absentee();
    sickLeave($user, '2026-03-09', '2026-03-10', 'acceptée', ['end_half' => true]);  // 1.5 days
    sickLeave($user, '2026-04-07', '2026-04-07', 'refusée');
    sickLeave($user, '2026-04-14', '2026-04-14', 'annulée');
    sickLeave($user, '2026-04-21', '2026-04-21', 'en attente');                       // declared, not refused: counts
    Demande::create(['user_id' => $user->id, 'type_conge' => 'annuel', 'date_debut' => '2026-05-05', 'date_fin' => '2026-05-05', 'date_demande' => '2026-05-01', 'etat' => 'acceptée']);

    expect(patternRow($user))->toMatchArray(['stops' => 2, 'days' => 2.5]);
});

test('once attendance tracking starts, unjustified absences are stops too', function () {
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'x', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-08']);
    $user = absentee();
    foreach (['2026-06-08', '2026-06-09', '2026-06-11', '2026-06-12'] as $day) {
        AttendanceRecord::create(['user_id' => $user->id, 'date' => $day, 'clock_in' => '08:30', 'clock_out' => '18:00']);
    }
    sickLeave($user, '2026-03-10', '2026-03-10');
    // Wednesday 10 June: no clocking, no leave. Today (15 June) is not over yet.

    $data = app(AbsencePatterns::class)->compute();
    $stops = app(AbsencePatterns::class)->stopsOf($user);

    expect($data['attendance_since'])->toBe('2026-06-08')
        ->and(patternRow($user))->toMatchArray(['stops' => 2, 'days' => 2.0])
        ->and($stops[1])->toMatchArray(['start' => '2026-06-10', 'kinds' => ['unjustified']]);
});

test('without attendance tracking only sick leave counts', function () {
    $user = absentee();
    sickLeave($user, '2026-03-10', '2026-03-10');

    expect(app(AbsencePatterns::class)->compute()['attendance_since'])->toBeNull()
        ->and(patternRow($user)['stops'])->toBe(1);
});

test('deactivated employees and people without stops are not listed', function () {
    $left = absentee(['deactivated_at' => '2026-05-01']);
    sickLeave($left, '2026-03-10', '2026-03-10');
    $fine = absentee();

    expect(patternRow($left))->toBeNull()->and(patternRow($fine))->toBeNull();
});

test('short absences next to a rest day are compared with chance', function () {
    $user = absentee();
    sickLeave($user, '2026-03-09', '2026-03-09');     // Monday
    sickLeave($user, '2026-03-18', '2026-03-18');     // Wednesday

    $summary = app(AbsencePatterns::class)->compute()['summary'];

    expect($summary['short'])->toBe(2)
        ->and($summary['short_next_to_rest_rate'])->toEqual(50)
        ->and($summary['by_chance_rate'])->toBeGreaterThan(35)->toBeLessThan(50);
});

test('Admin and RH see the page; Paie and employees do not', function () {
    $user = absentee();
    sickLeave($user, '2026-03-10', '2026-03-10');

    foreach ([Role::Admin, Role::Hr] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/admin/absences-repetees')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/AbsencePatterns')
                ->where('patterns.rows.0.id', $user->id)
                ->where('detail', null));
    }
    foreach ([Role::Payroll, Role::User] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/absences-repetees')->assertForbidden();
    }
});

test('the list and each employee\'s stops go to the personal data access log', function () {
    $hr = User::factory()->create(['role' => Role::Hr]);
    $user = absentee();
    sickLeave($user, '2026-03-10', '2026-03-10');

    $this->actingAs($hr)->get('/admin/absences-repetees')->assertOk();
    expect(PersonalDataAccess::where('action', 'absence_patterns')->where('actor_id', $hr->id)->whereNull('subject_id')->count())->toBe(1);

    // Opening one employee's stops: a partial reload, logged against that employee only.
    $version = $this->get('/admin/absences-repetees')->inertiaPage()['version'];
    $this->get('/admin/absences-repetees?employee='.$user->id, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'Admin/AbsencePatterns',
        'X-Inertia-Partial-Data' => 'detail',
    ])->assertOk()->assertJsonPath('props.detail.stops.0.start', '2026-03-10')->assertJsonMissingPath('props.patterns');

    expect(PersonalDataAccess::where('action', 'absence_pattern_detail')->where('subject_id', $user->id)->count())->toBe(1)
        ->and(PersonalDataAccess::where('action', 'absence_patterns')->count())->toBe(2);
});
