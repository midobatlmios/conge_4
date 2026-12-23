<?php

use App\Enums\AttestationStatus;
use App\Enums\Role;
use App\Models\Attestation;
use App\Models\CompanySetting;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Notifications\AttestationHandled;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\QrCode;
use chillerlan\QRCode\QRCode as QrReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

/*
 * The QR code of an attestation leads to a public page that says whether it is
 * genuine or revoked, without giving away who it is about.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

/** The text a phone reads in a QR image given as a data URI. */
function readQrCode(string $dataUri): string
{
    return (string) (new QrReader)->readFromBlob(base64_decode(str($dataUri)->after('base64,')->toString()));
}

/** Opens $url as someone who is not signed in. */
function visitAsGuest(string $url): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->get($url);
}

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-06-10 10:00:00');

    // A salary attestation of Atlas (company A): the one with the most to hide.
    $this->attestation = app(CurrentCompany::class)->run($this->a->company, function () {
        CompanySetting::create(['name' => 'Atlas Distribution', 'address' => '1 rue X', 'city' => 'Rabat', 'signatory_name' => 'R. Alaoui']);
        $this->a->employee->forceFill(['name' => 'Fatima-Zahra Bennani', 'hire_date' => '2021-03-01'])->save();
        EmployeeProfile::factory()->for($this->a->employee)->create(['cin' => 'AB123456']);
        $this->a->employee->contracts()->create(['type' => 'cdi', 'start_date' => '2021-03-01', 'gross_salary' => '12500']);

        $this->actingAs($this->a->hr)->post("/admin/users/{$this->a->employee->id}/attestations", ['type' => 'salaire', 'purpose' => 'Crédit immobilier'])
            ->assertSessionHasNoErrors();

        return $this->a->employee->attestations()->sole();
    });
    $this->url = app(CurrentCompany::class)->run($this->a->company, fn () => $this->attestation->verificationUrl());
});

test('the QR code printed on the attestation opens its check page: genuine, with initials only', function () {
    // What the PDF prints: the image a phone scans, and the same address in full.
    $html = app(CurrentCompany::class)->run($this->a->company, fn () => view('pdf.attestation', [
        'a' => $this->attestation->snapshot, 'logo' => null, 'verifyUrl' => $this->url, 'qrCode' => QrCode::dataUri($this->url),
    ])->render());
    preg_match('/<img src="(data:image\/png;base64,[^"]+)"/', $html, $image);

    expect(readQrCode($image[1]))->toBe($this->url)
        ->and($this->url)->toStartWith($this->a->url('/verifier/'))
        ->and($html)->toContain(implode('-', str_split($this->attestation->verification_code, 4)));

    $page = visitAsGuest(readQrCode($image[1]))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $page->assertInertia(fn (Assert $page) => $page->component('VerifyAttestation')
        ->where('attestation', [
            'revoked_at' => null,
            'revoked' => false,
            'type_label' => 'Attestation de salaire',
            'number' => 'ATT-2026-0001',
            'issued_at' => '2026-06-10',
            'company' => 'Atlas Distribution',
            'initials' => 'F. Z. B.',
        ]));

    // No personal data: not the name, CIN, salary or what the document is for.
    $this->assertCannotSee($page, 'Fatima', 'Bennani', 'AB123456', '12500', '12 500', 'Crédit immobilier');
});

test('the PDF is made with its QR code, on a single page with the signature', function () {
    $pdf = $this->actingAs($this->a->employee)->get("/attestations/{$this->attestation->id}/pdf")->assertOk()->getContent();

    expect($pdf)->toStartWith('%PDF')
        ->and(preg_match('~/Subtype\s*/Image~', $pdf))->toBe(1)
        ->and(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(1);
});

test('every attestation has its own code, readable on paper', function () {
    $codes = collect(range(1, 200))->map(fn () => Attestation::newVerificationCode());

    expect($codes->unique())->toHaveCount(200)
        ->and($codes->every(fn (string $code) => preg_match('/^[a-hjkmnp-z2-9]{16}$/', $code) === 1))->toBeTrue()
        ->and($this->attestation->verification_code)->toHaveLength(16);
});

test('a code typed by hand works in capitals or without dashes; an unknown one is said to be unknown', function () {
    $code = $this->attestation->verification_code;

    foreach ([$code, strtoupper($code), strtoupper(implode('-', str_split($code, 4)))] as $typed) {
        visitAsGuest($this->a->url("/verifier/{$typed}"))->assertOk();
    }

    foreach (['abcd-efgh-jkmn-pqrs', substr($code, 0, 15), '-', 'ATT-2026-0001', (string) $this->attestation->id] as $wrong) {
        visitAsGuest($this->a->url("/verifier/{$wrong}"))->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('VerifyAttestation')->where('attestation', null));
    }
});

test('HR revokes an attestation: the page says so without the reason, the PDF is gone, the employee is told', function () {
    $revoke = "/admin/attestations/{$this->attestation->id}/revoke";
    $this->travelTo('2026-06-20 09:00:00');

    $this->actingAs($this->a->hr)->put($revoke, [])->assertSessionHasErrors('reason');
    $this->actingAs($this->a->hr)->put($revoke, ['reason' => 'Salaire erroné'])->assertSessionHasNoErrors()->assertSessionHas('success');

    $attestation = Attestation::withoutGlobalScopes()->find($this->attestation->id);
    expect($attestation->status)->toBe(AttestationStatus::Revoked)
        ->and($attestation->revoked_by)->toBe($this->a->hr->id)
        ->and($attestation->revoked_at->toDateString())->toBe('2026-06-20')
        ->and($attestation->handled_by)->toBe($this->a->hr->id);

    Notification::assertSentTo($this->a->employee, function (AttestationHandled $notification) {
        $data = $notification->toArray($this->a->employee);

        return str_contains($data['message'], 'a été révoquée') && $data['comment'] === 'Salaire erroné'
            && $notification->toMail($this->a->employee)->subject === 'Votre attestation a été révoquée';
    });

    $page = visitAsGuest($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('attestation.revoked', true)
        ->where('attestation.revoked_at', '2026-06-20')
        ->where('attestation.issued_at', '2026-06-10'));
    $this->assertCannotSee($page, 'Salaire erroné', 'Bennani');

    foreach ([$this->a->employee, $this->a->hr] as $user) {
        $this->actingAs($user)->get("/attestations/{$attestation->id}/pdf")->assertNotFound();
    }

    // The people concerned see why, in the lists.
    foreach ([[$this->a->hr, '/admin/attestations'], [$this->a->employee, '/settings/attestations']] as [$user, $url]) {
        $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('attestations.0.status', 'revoquee')
            ->where('attestations.0.revocation_reason', 'Salaire erroné')
            ->where('attestations.0.revoked_by', $this->a->hr->name));
    }

    // Final: neither twice, nor issued again.
    $this->actingAs($this->a->hr)->put($revoke, ['reason' => 'x'])->assertStatus(422);
    $this->actingAs($this->a->hr)->put("/admin/attestations/{$attestation->id}/issue")->assertStatus(422);
});

test('only Admin and RH revoke, never their own; a request not issued yet cannot be revoked', function () {
    $revoke = "/admin/attestations/{$this->attestation->id}/revoke";
    $paie = User::factory()->create(['role' => Role::Payroll, 'company_id' => $this->a->company->id]);

    foreach ([$paie, $this->a->employee] as $user) {
        $this->actingAs($user)->put($revoke, ['reason' => 'x'])->assertForbidden();
    }

    app(CurrentCompany::class)->run($this->a->company, function () {
        $this->a->employee->forceFill(['role' => Role::Hr])->save();
        $this->waiting = $this->a->hr->attestations()->create(['type' => 'travail', 'status' => AttestationStatus::Requested, 'requested_by' => $this->a->hr->id]);
    });
    $this->actingAs($this->a->employee->fresh())->put($revoke, ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->a->admin)->put("/admin/attestations/{$this->waiting->id}/revoke", ['reason' => 'x'])->assertStatus(422);

    visitAsGuest($this->url)->assertInertia(fn (Assert $page) => $page->where('attestation.revoked', false));
});

test('company B neither confirms nor revokes company A\'s attestation', function () {
    visitAsGuest($this->url)->assertOk();

    if (! CompanyHost::single()) { // on one address, the code itself says which company
        visitAsGuest($this->b->url("/verifier/{$this->attestation->verification_code}"))->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->where('attestation', null));
    }
    $this->actingAs($this->b->hr)->put("/admin/attestations/{$this->attestation->id}/revoke", ['reason' => 'x'])->assertNotFound();

    visitAsGuest($this->url)->assertInertia(fn (Assert $page) => $page->where('attestation.revoked', false));
});

test('it stays checkable while the company is suspended, and by someone who has not accepted the privacy notice', function () {
    $this->a->employee->forceFill(['privacy_acknowledged_at' => null])->save();
    $this->actingAs($this->a->employee)->get($this->url)->assertOk();

    $this->a->company->suspend();

    $this->actingAs($this->a->hr)->get($this->a->url('/dashboard'))->assertForbidden();
    if (! CompanyHost::single()) {
        visitAsGuest($this->a->url('/login'))->assertForbidden();
    }
    visitAsGuest($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('VerifyAttestation')->where('attestation.revoked', false));
});
