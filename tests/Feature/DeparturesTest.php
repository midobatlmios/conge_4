<?php

use App\Enums\ChecklistKind;
use App\Enums\Role;
use App\Models\CompanySetting;
use App\Models\Departure;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Services\FinalSettlement;
use App\Services\LeaveCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.1b and 7.1c: departures, the final settlement, its PDFs and closing the account. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->employee = User::factory()->create(['role' => Role::User, 'hire_date' => '2018-03-01', 'job_title' => 'Chef comptable', 'name' => 'Salma Idrissi']);
    EmploymentContract::create([
        'user_id' => $this->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'job_title' => 'Comptable',
        'gross_salary' => '10000', 'start_date' => '2018-03-01',
    ]);
});

function recordDeparture(User $by, User $employee, array $data = [])
{
    return test()->actingAs($by)->post("/admin/users/{$employee->id}/departure", [
        'reason' => 'licenciement', 'notified_on' => '2026-05-31', 'last_day' => '2026-06-30',
        'notice_days' => 90, 'notice_worked' => false, ...$data,
    ]);
}

/** @return array<string, float> amount per line key */
function settlementAmounts(User $employee): array
{
    $departure = $employee->departures()->firstOrFail();

    return collect($departure->settlement['lines'])->mapWithKeys(fn ($line) => [$line['key'] => $line['amount']])->all();
}

test('the notice suggested comes from the category and the seniority', function () {
    $settlement = app(FinalSettlement::class);
    expect($settlement->suggestedNoticeDays($this->employee))->toBe(90); // cadre, 8 years

    $worker = User::factory()->create(['hire_date' => '2026-01-05']);
    EmploymentContract::create(['user_id' => $worker->id, 'type' => 'cdi', 'category' => 'ouvrier', 'start_date' => '2026-01-05']);
    expect($settlement->suggestedNoticeDays($worker->fresh()))->toBe(8)
        ->and($settlement->suggestedNoticeDays($worker->fresh(), '2028-01-05'))->toBe(30);
});

test('a dismissal with notice waived: last month, leave not taken, notice and art. 53 indemnity', function () {
    recordDeparture($this->hr, $this->employee)->assertSessionHasNoErrors();

    $calculator = app(LeaveCalculator::class)->forUser($this->employee);
    $leaveDays = $calculator->availableDays($this->employee, 2026, '2026-06-30') - $calculator->usedDaysUntil($this->employee->id, 2026, '2026-06-30');

    // 100 months = 8 years 4 months: 5 × 96 h + 3.333… × 144 h = 960 h, × 10 000 ÷ 191.
    expect($leaveDays)->toBeGreaterThan(0)
        ->and(settlementAmounts($this->employee))->toEqual([
            'salary' => 10000.0,
            'leave' => round($leaveDays * 10000 / 26, 2),
            'notice' => 30000.0,
            'severance' => round(960 * 10000 / 191, 2),
            'other' => 0.0,
        ]);
});

test('a resignation with notice worked has no notice or dismissal indemnity; a payslip already locked is not paid twice', function () {
    $run = PayrollRun::create(['month' => '2026-06-01', 'status' => 'locked']);
    Payslip::forceCreate(['payroll_run_id' => $run->id, 'user_id' => $this->employee->id, 'inputs' => [], 'figures' => []]);

    recordDeparture($this->hr, $this->employee, ['reason' => 'demission', 'notice_worked' => true])->assertSessionHasNoErrors();

    $amounts = settlementAmounts($this->employee);
    expect(array_keys($amounts))->toBe(['salary', 'leave', 'other'])
        ->and($amounts['salary'])->toEqual(0);
});

test('a dismissal before 6 months has no legal indemnity; the last month is paid pro rata', function () {
    $new = User::factory()->create(['role' => Role::User, 'hire_date' => '2026-02-01']);
    EmploymentContract::create(['user_id' => $new->id, 'type' => 'cdi', 'category' => 'employe', 'gross_salary' => '6200', 'start_date' => '2026-02-01']);

    recordDeparture($this->hr, $new, ['last_day' => '2026-06-10', 'notice_worked' => true, 'notice_days' => 8])->assertSessionHasNoErrors();

    $departure = $new->departures()->first();
    expect(settlementAmounts($new))->not->toHaveKey('severance')
        ->and(settlementAmounts($new)['salary'])->toEqual(round(6200 * 10 / 30, 2))
        ->and($departure->settlement['warnings'][0])->toContain('Moins de 6 mois');
});

test('recording a departure starts the departure checklist; moving the last day moves its due dates', function () {
    recordDeparture($this->hr, $this->employee);
    $departure = $this->employee->departures()->first();
    $checklist = $this->employee->checklists()->where('kind', ChecklistKind::Departure)->firstOrFail();
    $task = $checklist->tasks->firstWhere('title', 'Entretien de départ');

    expect($task->due_on->toDateString())->toBe('2026-06-25');

    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}", [
        'reason' => 'licenciement', 'notified_on' => '2026-05-31', 'last_day' => '2026-07-10', 'notice_days' => 90, 'notice_worked' => false,
    ])->assertSessionHasNoErrors();

    expect($task->fresh()->due_on->toDateString())->toBe('2026-07-05')
        ->and($checklist->fresh()->reference_date->toDateString())->toBe('2026-07-10');
});

test('HR adjusts the amounts, locks them, and nothing changes until reopened', function () {
    recordDeparture($this->hr, $this->employee, ['reason' => 'accord', 'notice_days' => 0]);
    $departure = $this->employee->departures()->first();

    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/settlement", [
        'amounts' => ['salary' => 10000, 'leave' => 2000, 'other' => 45000], 'other_label' => 'Indemnité de départ négociée',
    ])->assertSessionHasNoErrors();
    $departure->refresh();
    expect($departure->total())->toBe(57000.0)
        ->and(collect($departure->settlement['lines'])->firstWhere('key', 'other')['label'])->toBe('Indemnité de départ négociée');

    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/lock")->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/settlement", ['amounts' => ['other' => 1]])->assertSessionHasErrors('settlement');
    expect($departure->fresh()->total())->toBe(57000.0);

    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/unlock")->assertRedirect();
    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/settlement", ['amounts' => ['other' => 1]])->assertSessionHasNoErrors();
});

test('who may record a departure', function () {
    $paie = User::factory()->create(['role' => Role::Payroll]);
    $admin = User::factory()->create(['role' => Role::Admin]);
    User::factory()->create(['role' => Role::Admin]);

    recordDeparture($paie, $this->employee)->assertForbidden();
    recordDeparture($this->hr, $admin)->assertForbidden(); // RH handles plain employees only
    recordDeparture($this->hr, $this->hr)->assertForbidden();
    recordDeparture($this->hr, $this->employee)->assertSessionHasNoErrors();
    recordDeparture($this->hr, $this->employee)->assertSessionHasErrors('reason'); // already recorded

    // Paie reads it on the employee file, amounts included.
    $this->actingAs($paie)->get("/admin/users/{$this->employee->id}")->assertInertia(fn (Assert $page) => $page
        ->where('departure.reason', 'licenciement')
        ->where('departure.settlement.lines.0.key', 'salary'));
});

test('the certificat de travail lists the jobs; the receipt exists once the settlement is locked', function () {
    CompanySetting::create(['name' => 'Atlas Distribution', 'address' => '1 rue X', 'city' => 'Rabat', 'signatory_name' => 'Karim Alaoui', 'ice' => '001234567000089']);
    EmployeeProfile::factory()->for($this->employee)->create(['cin' => 'AB123456', 'gender' => 'femme']);
    recordDeparture($this->hr, $this->employee);
    $departure = $this->employee->departures()->first();

    $this->actingAs($this->hr)->get("/admin/departures/{$departure->id}/certificat")
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->hr)->get("/admin/departures/{$departure->id}/recu")->assertNotFound();

    $this->actingAs($this->hr)->put("/admin/departures/{$departure->id}/lock");
    $this->actingAs($this->hr)->get("/admin/departures/{$departure->id}/recu")
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->employee)->get("/admin/departures/{$departure->id}/recu")->assertForbidden();
});

test('departures:close deactivates the account after the last day and ends the open contract', function () {
    recordDeparture($this->hr, $this->employee);

    $this->artisan('departures:close')->assertSuccessful();
    expect($this->employee->fresh()->isActive())->toBeTrue(); // the last day has not passed

    $this->travelTo('2026-07-01 01:00:00');
    $this->artisan('departures:close')->assertSuccessful();

    $employee = $this->employee->fresh();
    expect($employee->isActive())->toBeFalse()
        ->and($employee->deactivated_at->toDateString())->toBe('2026-06-30')
        ->and($employee->contracts->first()->end_date->toDateString())->toBe('2026-06-30');
});

test('removing a departure removes its open checklist', function () {
    recordDeparture($this->hr, $this->employee);
    $departure = $this->employee->departures()->first();

    $this->actingAs($this->hr)->delete("/admin/departures/{$departure->id}")->assertRedirect();

    expect(Departure::count())->toBe(0)
        ->and($this->employee->checklists()->count())->toBe(0);
});
