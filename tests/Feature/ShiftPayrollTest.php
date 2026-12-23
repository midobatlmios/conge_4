<?php

use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Models\EmploymentContract;
use App\Models\Holiday;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Models\WorkCycle;
use App\Services\PayrollJournal;
use App\Services\PayrollReport;
use App\Services\PayslipCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\PlansShifts;

uses(RefreshDatabase::class, PlansShifts::class);

// June 2026: 26 days from Monday to Saturday. The 29th, a Monday, is a public holiday here.
beforeEach(function () {
    $this->travelTo('2026-07-10');
    CompanySetting::create(['name' => 'Atlas', 'address' => 'x', 'city' => 'Casablanca', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-29']);
    Holiday::create(['name' => 'Fête', 'date' => '2026-06-29', 'recurring' => false]);
    $this->user = User::factory()->create(['role' => Role::User, 'hire_date' => '2026-01-01']);
    EmploymentContract::create(['user_id' => $this->user->id, 'type' => 'cdi', 'category' => 'employe', 'gross_salary' => '5730', 'start_date' => '2026-01-01']);
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
});

function clockedTwoDays(User $user): void
{
    foreach (['2026-06-29' => '14:00', '2026-06-30' => '16:00'] as $date => $out) {
        AttendanceRecord::create(['user_id' => $user->id, 'date' => $date, 'clock_in' => '06:00', 'clock_out' => $out]);
    }
}

test('the payslip follows the planning: days of the month, overtime, work on a public holiday paid once more', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Matin', '06:00', '14:00'), 6, worksHolidays: true));
    clockedTwoDays($this->user);
    $calculator = app(PayslipCalculator::class);
    $month = now()->parse('2026-06-01');

    $inputs = $calculator->inputs($this->user, $month);
    expect($inputs)->toMatchArray(['month_days' => 25, 'employed_days' => 25, 'absent_days' => 0.0, 'holiday_hours' => 8.0])
        ->and($inputs['overtime_hours'])->toEqual(['25' => 2, '50' => 0, '100' => 0]);

    // 5 730 ÷ 191 = 30 DH an hour: 2 h × 1.25 = 75, and 8 h once more = 240.
    $figures = $calculator->compute($inputs, $month);
    expect($figures)->toMatchArray(['overtime' => 75.0, 'holiday_rate' => 30.0, 'holiday_work' => 240.0, 'gross' => 6045.0]);

    // Ordinary month, for loans: without it.
    $this->travelTo('2026-06-30');
    expect($calculator->ordinaryNet($this->user))->toBeLessThan(5730.0);

    $row = app(PayrollReport::class)->rows($month)->firstWhere('id', $this->user->id);
    expect($row['holiday_hours'])->toEqual(8)->and($row['overtime_25'])->toEqual(2);
});

test('a company that pays holiday work more says so in « Taux de paie »', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Matin', '06:00', '14:00'), 6, worksHolidays: true));
    clockedTwoDays($this->user);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $rates = $this->get('/admin/payroll-rates?year=2026')->assertOk()->inertiaPage()['props']['rates'];
    expect($rates['holiday_work_factor'])->toEqual(1);

    $rates['employer'] = collect($rates['employer'])->pluck('rate', 'key')->all();
    $this->put('/admin/payroll-rates', [...$rates, 'holiday_work_factor' => 9])->assertSessionHasErrors('holiday_work_factor');
    $this->put('/admin/payroll-rates', [...$rates, 'holiday_work_factor' => 1.5])->assertSessionHasNoErrors();

    // 8 h × 30 DH × 1.5.
    $calculator = app(PayslipCalculator::class);
    $month = now()->parse('2026-06-01');
    expect($calculator->compute($calculator->inputs($this->user, $month), $month)['holiday_work'])->toEqual(360);
});

test('Paie can change the hours of the holiday, and recalculating keeps them', function () {
    $this->plan($this->user, $this->weekOf($this->shift('Matin', '06:00', '14:00'), 6, worksHolidays: true));
    clockedTwoDays($this->user);
    $this->actingAs($this->paie)->post('/admin/payslips/prepare', ['month' => '2026-06'])->assertSessionHas('success');
    $payslip = Payslip::sole();
    $form = ['unpaid_days' => 0, 'absent_days' => 0, 'overtime_hours' => ['25' => 2, '50' => 0, '100' => 0], 'bonuses' => [], 'advances' => []];

    // Not sent: unchanged.
    $this->actingAs($this->paie)->put("/admin/payslips/{$payslip->id}/inputs", $form)->assertSessionHasNoErrors();
    expect($payslip->fresh()->figures['holiday_work'])->toEqual(240)->and($payslip->fresh()->inputs['adjusted']['holiday'])->toBeFalse();

    $this->actingAs($this->paie)->put("/admin/payslips/{$payslip->id}/inputs", [...$form, 'holiday_hours' => 0])->assertSessionHasNoErrors();
    $this->actingAs($this->paie)->post('/admin/payslips/'.PayrollRun::sole()->id.'/recalculate')->assertSessionHas('success');
    expect($payslip->fresh()->figures['holiday_work'])->toEqual(0)
        ->and($payslip->fresh()->inputs['holiday_from_attendance'])->toEqual(8)
        ->and($payslip->fresh()->inputs['adjusted']['holiday'])->toBeTrue();
    $this->actingAs($this->paie)->get("/bulletins/{$payslip->id}/pdf")->assertOk();

    $sheet = IOFactory::load(app(PayrollJournal::class)->toXlsx(PayrollRun::sole()))->getSheet(0)->toArray();
    expect(collect($sheet)->flatten()->contains('Jours fériés travaillés'))->toBeTrue();
});

test('a month with no planned day is still paid, by calendar days', function () {
    // A week of work, then seven weeks off: nothing from 1 June to 19 July.
    $morning = $this->shift('Matin', '06:00', '14:00')->id;
    $season = WorkCycle::create(['name' => 'Saison', 'weekly' => true, 'days' => [...array_fill(0, 7, $morning), ...array_fill(0, 49, null)]]);
    $this->plan($this->user, $season, '2026-05-25');
    CompanySetting::current()->update(['attendance_started_on' => null]);
    $this->user->update(['hire_date' => '2026-06-16']);
    EmploymentContract::query()->update(['start_date' => '2026-06-16']);

    $inputs = app(PayslipCalculator::class)->inputs($this->user->fresh(), now()->parse('2026-06-01'));
    expect($inputs)->toMatchArray(['month_days' => 30, 'employed_days' => 15]);
});
