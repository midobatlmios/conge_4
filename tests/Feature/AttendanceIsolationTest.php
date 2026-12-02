<?php

use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\CompanySetting;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.11: clock-ins and corrections stay in their company; each has its own schedule. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-10 08:35:00');
    $settings = ['name' => 'X', 'address' => 'x', 'city' => 'x', 'signatory_name' => 'X', 'attendance_started_on' => '2026-06-01'];
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, fn () => CompanySetting::create($settings));
    $current->run($this->b->company, fn () => CompanySetting::create([...$settings, 'work_start' => '09:00']));

    $this->actingAs($this->a->employee)->post('/pointage/arrivee')->assertSessionHas('success');
    $this->post('/pointage/corrections', ['date' => '2026-06-09', 'clock_in' => '08:30', 'clock_out' => '17:45', 'reason' => 'Oubli du badge chez Atlas'])
        ->assertSessionHasNoErrors();
    $this->record = AttendanceRecord::sole();
    $this->correction = AttendanceCorrection::sole();
});

test('clock-ins and corrections carry their company', function () {
    expect($this->record->company_id)->toBe($this->a->company->id)
        ->and($this->correction->company_id)->toBe($this->a->company->id);
});

test('company B cannot approve or refuse company A\'s corrections', function () {
    $this->actingAs($this->b->hr);

    $this->put("/pointage/corrections/{$this->correction->id}/approve")->assertNotFound();
    $this->put("/pointage/corrections/{$this->correction->id}/refuse", ['refusal_reason' => 'x'])->assertNotFound();

    expect(AttendanceCorrection::withoutGlobalScopes()->find($this->correction->id)->status)->toBe('pending');
});

test('company B\'s attendance report, export and corrections show none of company A\'s people', function () {
    $nameA = $this->a->employee->name;
    $this->actingAs($this->a->hr);
    $this->assertStringContainsString($nameA, json_encode($this->get('/admin/attendance?month=2026-06')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));
    $this->assertStringContainsString('Oubli du badge chez Atlas', json_encode($this->get('/pointage/corrections')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->actingAs($this->b->hr);
    $this->assertCannotSee($this->get('/admin/attendance?month=2026-06'), $nameA);
    $this->assertCannotSee($this->get('/admin/attendance/export?month=2026-06'), $nameA);
    $this->assertCannotSee($this->get('/pointage/corrections'), 'Oubli du badge chez Atlas', $nameA);
});

test('each company clocks in against its own schedule', function () {
    // 08:35: 5 minutes late at A (08:30, within tolerance), early at B (09:00).
    $this->actingAs($this->b->employee)->post('/pointage/arrivee')->assertSessionHas('success');

    expect(AttendanceRecord::sole()->company_id)->toBe($this->b->company->id)
        ->and($this->actingAs($this->b->hr)->get('/admin/attendance')->inertiaPage()['props']['schedule']['start'])->toBe('09:00');
});
