<?php

use App\Enums\Role;
use App\Models\Demande;
use App\Models\Department;
use App\Models\User;
use App\Services\Analytics\AbsenceForecast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Wednesday 10 June 2026: past months March–May, forecast June–August.
beforeEach(function () {
    $this->travelTo('2026-06-10 10:00');
    $department = Department::create(['name' => 'Logistique']);
    $this->team = User::factory()->count(5)->create(['role' => Role::User, 'hire_date' => '2020-01-01', 'department_id' => $department->id]);
});

function forecastLeave(User $user, string $type, string $start, string $end): Demande
{
    return Demande::create([
        'user_id' => $user->id, 'type_conge' => $type, 'date_debut' => $start, 'date_fin' => $end,
        'date_demande' => $start, 'etat' => 'acceptée',
    ]);
}

function forecastCell(string $group, string $month): array
{
    $data = app(AbsenceForecast::class)->compute();
    $index = collect($data['months'])->search(fn (array $m) => $m['month'] === $month);

    return collect($data['groups'])->firstWhere('name', $group)['months'][$index];
}

test('seasonal average and low–high range from the same month of past years, scaled to today\'s headcount', function () {
    forecastLeave($this->team[0], 'annuel', '2024-05-13', '2024-05-16');   // May 2024: 4 days (first data)
    forecastLeave($this->team[1], 'annuel', '2025-05-12', '2025-05-19');   // May 2025: 6 days
    forecastLeave($this->team[2], 'annuel', '2026-05-11', '2026-05-13');   // May 2026: 3 days (what happened)
    forecastLeave($this->team[0], 'maladie', '2024-07-01', '2024-07-05');  // July 2024: 5 sick days
    forecastLeave($this->team[3], 'maladie', '2025-07-07', '2025-07-18');  // July 2025: 10 sick days
    forecastLeave($this->team[4], 'annuel', '2026-08-03', '2026-08-05');   // August 2026: 3 days already accepted

    $july = forecastCell('Logistique', '2026-07');
    expect($july['people'])->toBe(5)
        ->and($july['sick'])->toMatchArray(['years' => 2, 'expected' => 7.5, 'low' => 5.0, 'high' => 10.0, 'actual' => null, 'booked' => 0.0]);

    // A past month: its forecast next to what happened.
    expect(forecastCell('Logistique', '2026-05')['planned'])->toMatchArray([
        'years' => 2, 'expected' => 5.0, 'low' => 4.0, 'high' => 6.0, 'actual' => 3.0, 'booked' => null,
    ]);

    expect(forecastCell('Logistique', '2026-08')['planned'])->toMatchArray(['booked' => 3.0])
        ->and(forecastCell('Toute l’entreprise', '2026-07')['sick']['expected'])->toEqual(7.5);
});

test('a past month only uses the years before it: what the page showed at the time', function () {
    forecastLeave($this->team[0], 'annuel', '2024-04-06', '2024-04-06');   // a Saturday: no day, but data starts in April 2024
    forecastLeave($this->team[0], 'annuel', '2024-05-13', '2024-05-16');
    forecastLeave($this->team[1], 'annuel', '2025-05-12', '2025-05-19');
    forecastLeave($this->team[2], 'annuel', '2026-05-11', '2026-05-13');

    // May 2026's 3 days are not in May 2026's own forecast, nor (being in the future then) in any earlier one.
    expect(forecastCell('Logistique', '2026-05')['planned']['expected'])->toEqual(5);
});

test('with fewer than 2 past years for a month: no forecast (pas assez d\'historique)', function () {
    forecastLeave($this->team[0], 'maladie', '2025-07-07', '2025-07-11');  // data starts July 2025

    $july = forecastCell('Logistique', '2026-07')['sick'];
    $june = forecastCell('Logistique', '2026-06')['sick'];

    expect($july)->toMatchArray(['years' => 1, 'expected' => null, 'low' => null, 'high' => null])
        ->and($june['years'])->toBe(0);                                     // June 2025 is before the first data
});

test('people who left count in the years they were there, not in today\'s headcount', function () {
    $left = User::factory()->create(['role' => Role::User, 'hire_date' => '2020-01-01', 'department_id' => $this->team[0]->department_id, 'deactivated_at' => '2026-01-01']);
    forecastLeave($left, 'maladie', '2024-07-01', '2024-07-05');           // 5 days among 6 people
    forecastLeave($this->team[0], 'maladie', '2025-07-07', '2025-07-18');  // 10 days among 6 people

    // (5/6 + 10/6) / 2 × 5 people today = 6.25.
    expect(forecastCell('Logistique', '2026-07')['sick'])->toMatchArray(['expected' => 6.3, 'low' => 4.2, 'high' => 8.3]);
});

test('unpaid and refused leave are not counted; small departments go into « Autres »', function () {
    $small = Department::create(['name' => 'Direction']);
    User::factory()->count(2)->create(['role' => Role::User, 'hire_date' => '2020-01-01', 'department_id' => $small->id]);
    forecastLeave($this->team[0], 'sans_solde', '2026-04-06', '2026-04-10');
    Demande::create(['user_id' => $this->team[1]->id, 'type_conge' => 'annuel', 'date_debut' => '2026-04-13', 'date_fin' => '2026-04-17', 'date_demande' => '2026-04-01', 'etat' => 'refusée']);

    $names = collect(app(AbsenceForecast::class)->compute()['groups'])->pluck('name');
    $april = forecastCell('Logistique', '2026-04');

    expect($names->all())->toBe(['Logistique', 'Autres', 'Toute l’entreprise'])
        ->and($april['sick']['actual'])->toEqual(0)
        ->and($april['planned']['actual'])->toEqual(0);
});

test('the forecast is on « Couverture des équipes » for Admin and RH', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Hr]))->get('/admin/couverture')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('forecast.months', 6)
            ->where('forecast.months.0.month', '2026-03')
            ->where('forecast.months.3.current', true)
            ->where('forecast.min_years', 2));
});
