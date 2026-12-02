<?php

use App\Models\Attestation;
use App\Models\CompanySetting;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TwoCompanies;

/* 8.13: attestations stay in their company, which numbers and prints its own. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** Settings and an employee ready for a work attestation, in the current company. */
function attestationReady(User $employee, string $company): void
{
    CompanySetting::create(['name' => $company, 'address' => '1 rue X', 'city' => 'Rabat', 'signatory_name' => 'Signataire '.$company, 'ice' => '001234567000089']);
    $employee->forceFill(['hire_date' => '2021-03-01', 'job_title' => 'Comptable'])->save();
    EmployeeProfile::factory()->for($employee)->create(['cin' => 'AB123456', 'gender' => 'femme']);
    $employee->contracts()->create(['type' => 'cdi', 'start_date' => '2021-03-01', 'gross_salary' => '12500']);
}

/** The employee asks for a work attestation and their HR issues it. */
function issueAttestation(User $employee, User $hr): Attestation
{
    test()->actingAs($employee)->post('/attestations', ['type' => 'travail', 'purpose' => 'Visa'])->assertSessionHasNoErrors();
    $attestation = Attestation::where('user_id', $employee->id)->latest('id')->first();
    test()->actingAs($hr)->put("/admin/attestations/{$attestation->id}/issue")->assertSessionHasNoErrors();

    return $attestation->fresh();
}

beforeEach(function () {
    $this->travelTo('2026-06-10 10:00:00');
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, fn () => attestationReady($this->a->employee, 'Atlas Distribution'));
    $current->run($this->b->company, fn () => attestationReady($this->b->employee, 'Bennani Textile'));

    $this->attestationA = issueAttestation($this->a->employee, $this->a->hr);
});

test('each company numbers its own attestations from 0001', function () {
    $b = issueAttestation($this->b->employee, $this->b->hr);
    $a2 = issueAttestation($this->a->employee, $this->a->hr);

    expect($this->attestationA->number)->toBe('ATT-2026-0001')
        ->and($b->number)->toBe('ATT-2026-0001')
        ->and($a2->number)->toBe('ATT-2026-0002')
        ->and([$this->attestationA->company_id, $b->company_id])->toBe([$this->a->company->id, $this->b->company->id]);
});

test('each attestation prints its own company', function () {
    $b = issueAttestation($this->b->employee, $this->b->hr);

    expect(json_encode($this->attestationA->snapshot, JSON_UNESCAPED_UNICODE))->toContain('Atlas Distribution')->not->toContain('Bennani Textile')
        ->and(json_encode($b->snapshot, JSON_UNESCAPED_UNICODE))->toContain('Bennani Textile')->not->toContain('Atlas Distribution');
});

test('company B gets 404 on company A\'s attestation PDF and cannot issue or refuse it', function () {
    $this->actingAs($this->a->employee)->get("/attestations/{$this->attestationA->id}/pdf")->assertOk();

    foreach ([$this->b->admin, $this->b->hr, $this->b->employee] as $user) {
        $this->assertNotFoundFor($user, "/attestations/{$this->attestationA->id}/pdf");
    }
    $this->actingAs($this->b->hr);
    $this->put("/admin/attestations/{$this->attestationA->id}/issue")->assertNotFound();
    $this->put("/admin/attestations/{$this->attestationA->id}/refuse", ['refusal_reason' => 'x'])->assertNotFound();
});

test('company B\'s attestation lists show none of company A\'s', function () {
    $nameA = $this->a->employee->name;
    $this->assertStringContainsString($nameA, json_encode($this->actingAs($this->a->hr)->get('/admin/attestations')->inertiaPage()['props'], JSON_UNESCAPED_UNICODE));

    $this->assertCannotSee($this->actingAs($this->b->hr)->get('/admin/attestations'), $nameA, 'ATT-2026-0001');
    $this->assertCannotSee($this->actingAs($this->b->employee)->get('/settings/attestations'), 'ATT-2026-0001');
});

test('company B cannot ask HR for an attestation for company A\'s employee', function () {
    $this->actingAs($this->b->hr)->post("/admin/users/{$this->a->employee->id}/attestations", ['type' => 'travail'])->assertNotFound();
});
