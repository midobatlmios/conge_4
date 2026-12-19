<?php

use App\Enums\Role;
use App\Models\Demande;
use App\Models\EmploymentContract;
use App\Models\User;
use App\Notifications\BalanceForecastReminder;
use App\Services\Analytics\BalanceForecast;
use App\Services\Reminders;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// Thursday 1 October 2026: 9 months gone, 2.97 left. 18 days a year, no seniority bonus before 5 years.
beforeEach(fn () => $this->travelTo('2026-10-01 09:00'));

function forecastee(array $attributes = []): User
{
    return User::factory()->create(['role' => Role::User, 'hire_date' => '2024-01-01', ...$attributes]);
}

function annualLeave(User $user, string $start, string $end): Demande
{
    return Demande::create([
        'user_id' => $user->id, 'type_conge' => 'annuel', 'date_debut' => $start, 'date_fin' => $end,
        'date_demande' => $start, 'etat' => 'acceptée',
    ]);
}

function forecastRow(User $user): array
{
    return collect(app(BalanceForecast::class)->forecast())->firstWhere('id', $user->id);
}

test('at the current pace: days taken per month so far, projected to 31 December', function () {
    $user = forecastee();
    annualLeave($user, '2026-03-02', '2026-03-05');    // 4 days
    annualLeave($user, '2026-07-06', '2026-07-09');    // 4 days: 8 in 9 months

    // 18 − (8 + 8/9 × 2.97) = 7.36 → 7 (half days, rounded down).
    expect(forecastRow($user))->toMatchArray([
        'earned' => 18.0, 'taken' => 8.0, 'planned' => 0.0, 'left' => 7.0, 'lost' => 0.0,
        'horizon' => '2026-12-31', 'contract_ends' => false,
    ]);
});

test('leave already accepted for later counts when it is more than the pace', function () {
    $user = forecastee();
    annualLeave($user, '2026-03-02', '2026-03-05');
    annualLeave($user, '2026-07-06', '2026-07-09');
    annualLeave($user, '2026-12-21', '2026-12-24');    // 4 days planned > 2.6 at the pace

    expect(forecastRow($user))->toMatchArray(['taken' => 8.0, 'planned' => 4.0, 'forecast_used' => 12.0, 'left' => 6.0]);
});

test('a mid-year hire earns from the hire date only', function () {
    $user = forecastee(['hire_date' => '2026-06-01']);

    // June to December: 7 months of 1.5 days.
    expect(forecastRow($user))->toMatchArray(['earned' => 10.5, 'taken' => 0.0, 'left' => 10.5, 'contract_ends' => false]);
});

test('a contract ending this year stops the forecast at its end: days left then are not carried over', function () {
    $user = forecastee(['hire_date' => '2026-02-01']);
    EmploymentContract::create(['user_id' => $user->id, 'type' => 'cdd', 'category' => 'employe', 'gross_salary' => '6000', 'start_date' => '2026-02-01', 'end_date' => '2026-11-30']);
    annualLeave($user, '2026-08-03', '2026-08-06');    // 4 days in 8 months: 0.5 a month

    // Earned February → November: 10 months = 15 days; 4 taken + 0.5 × 1.97 to come.
    expect(forecastRow($user))->toMatchArray([
        'earned' => 15.0, 'taken' => 4.0, 'left' => 10.0, 'horizon' => '2026-11-30', 'contract_ends' => true,
    ]);

    // Renewed: the forecast goes to 31 December again.
    EmploymentContract::create(['user_id' => $user->id, 'type' => 'cdd', 'category' => 'employe', 'gross_salary' => '6000', 'start_date' => '2026-12-01', 'end_date' => '2027-11-30']);
    expect(forecastRow($user->fresh()))->toMatchArray(['earned' => 16.5, 'contract_ends' => false, 'horizon' => '2026-12-31']);
});

test('carried-in days that expire before the horizon unused are lost', function () {
    app(CurrentCompany::class)->get()->forceFill(['leave_settings' => ['carry_over_expiry' => '12-31']])->save();
    app(LeaveRules::class)->flush();
    $user = forecastee(['created_at' => '2025-01-01']);
    annualLeave($user, '2025-05-05', '2025-05-08');    // 4 days used in 2025: 14 carried into 2026
    annualLeave($user, '2026-03-02', '2026-03-05');    // 4 days in 2026 (carried days first)

    $row = forecastRow($user);

    // Used by 31 Dec: 4 + 4/9 × 2.97 = 5.3 of the 14 carried; 8.7 lost; all 18 earned left.
    expect($row['carried'])->toEqual(14)
        ->and($row['lost'])->toEqual(8.5)
        ->and($row['left'])->toEqual(18);
});

test('with the default expiry (31 March, already past) carried days are settled: nothing lost now', function () {
    $user = forecastee(['created_at' => '2025-01-01']);
    annualLeave($user, '2025-05-05', '2025-05-08');    // 14 carried, unused by 31 March 2026

    expect(forecastRow($user))->toMatchArray(['carried' => 14.0, 'lost' => 0.0, 'left' => 18.0]);
});

test('« Indicateurs RH » lists the concerned employees for the current year only', function () {
    $hr = User::factory()->create(['role' => Role::Hr]);
    $fine = forecastee();
    annualLeave($fine, '2026-02-02', '2026-02-13');    // 10 days in 9 months: about 3 left
    $concerned = forecastee(['hire_date' => '2026-06-01']);

    $this->actingAs($hr)->get('/admin/indicators?year=2026')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('forecastMinDays', 5)
            ->has('forecast', fn (Assert $rows) => $rows->each(fn (Assert $row) => $row->whereNot('id', $fine->id)->etc()))
            ->where('forecast', fn ($rows) => collect($rows)->contains('id', $concerned->id)));

    $this->actingAs($hr)->get('/admin/indicators?year=2025')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('forecast', null));
});

test('in October each manager gets one reminder listing the team members concerned', function () {
    Notification::fake();
    $manager = forecastee();
    $concerned = forecastee(['hire_date' => '2026-06-01', 'manager_id' => $manager->id, 'name' => 'Sara Bennani']);
    $fine = forecastee(['manager_id' => $manager->id]);
    annualLeave($fine, '2026-02-02', '2026-02-13');

    expect(app(Reminders::class)->run()['forecast'])->toBe(1);
    Notification::assertSentTo($manager, BalanceForecastReminder::class, function (BalanceForecastReminder $n) use ($manager, $fine) {
        $data = $n->toArray($manager);

        return $data['year'] === 2026 && str_contains($data['comment'], 'Sara Bennani') && ! str_contains($data['comment'], $fine->name)
            && str_contains($n->toMail($manager)->render(), '10,5 j restants au 31/12/2026');
    });

    // Once a year: not again on the next working days of October.
    $this->travelTo('2026-10-02 09:00');
    expect(app(Reminders::class)->run()['forecast'])->toBe(0);
});

test('no balance reminder outside October', function () {
    Notification::fake();
    $manager = forecastee();
    forecastee(['hire_date' => '2026-06-01', 'manager_id' => $manager->id]);

    $this->travelTo('2026-09-15 09:00');
    expect(app(Reminders::class)->run()['forecast'])->toBe(0);
    Notification::assertNothingSentTo($manager);
});
