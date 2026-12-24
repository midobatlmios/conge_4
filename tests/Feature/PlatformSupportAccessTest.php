<?php

use App\Models\Company;
use App\Models\PersonalDataAccess;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

/*
 * 8.32: support access ("voir en tant que"). Only while the company's
 * Administrateur allows it, at most an hour, read-only, and written to the
 * company's access log, where its Administrateur sees who looked and when.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function supportAdminUrl(Company $company): string
{
    return CompanyHost::adminUrl('/entreprises/'.$company->id.'/support');
}

/** company A's access log entries of $action, oldest first */
function supportLog(Company $company, string $action)
{
    return app(CurrentCompany::class)->run($company, fn () => PersonalDataAccess::where('action', $action)->orderBy('id')->get());
}

/** The platform admin asks for a visit; returns the one-time link on the company's subdomain. */
function startSupportLink($test, Company $company): string
{
    Auth::guard('platform')->setUser(PlatformAdmin::firstOrCreate(['email' => 'owner@platform.test'], ['name' => 'Sara Support', 'password' => 'a-long-password']));
    $location = $test->post(supportAdminUrl($company))->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith(app(CompanyHost::class)->url($company, '/support/'));

    return $location;
}

test('only the Administrateur allows or withdraws support access, and it is logged', function () {
    $this->actingAs($this->a->hr)->post($this->a->url('/admin/privacy/support'), ['days' => 3])->assertForbidden();
    $this->actingAs($this->a->admin)->post($this->a->url('/admin/privacy/support'), ['days' => 5])->assertSessionHasErrors('days');

    $this->actingAs($this->a->admin)->post($this->a->url('/admin/privacy/support'), ['days' => 3])->assertSessionHas('success');
    $company = $this->a->company->fresh();
    expect($company->allowsSupportAccess())->toBeTrue()
        ->and($company->support_access_until->diffInDays(now()->addDays(3)) < 1)->toBeTrue()
        ->and($this->b->company->fresh()->allowsSupportAccess())->toBeFalse()
        ->and(supportLog($company, 'support_allow')->sole()->actor_id)->toBe($this->a->admin->id);

    $this->actingAs($this->a->admin)->get($this->a->url('/admin/privacy'))->assertInertia(fn (Assert $page) => $page
        ->where('support', null) // The shared prop of the banner: nobody is visiting.
        ->where('supportAccess.until', fn (?string $until) => $until !== null)
        ->where('supportAccess.visits.0.action', 'Accès du support autorisé'));

    $this->actingAs($this->a->admin)->delete($this->a->url('/admin/privacy/support'))->assertSessionHas('success');
    expect($company->fresh()->allowsSupportAccess())->toBeFalse()
        ->and(supportLog($company, 'support_revoke'))->toHaveCount(1);
});

test('the platform cannot look at a company that did not allow it', function () {
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Sara Support', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));

    $this->post(supportAdminUrl($this->a->company))->assertRedirect()->assertSessionHas('error');

    // Expired permission: same.
    $this->a->company->forceFill(['support_access_until' => now()->subMinute()])->save();
    $this->post(supportAdminUrl($this->a->company))->assertSessionHas('error');

    // Company users can't start it.
    Auth::guard('platform')->logout();
    $this->actingAs($this->a->admin)->post(supportAdminUrl($this->a->company))->assertRedirect(CompanyHost::adminUrl('/login'));
});

test('a support visit signs in as the Administrateur, read-only, and is logged', function () {
    $this->a->company->forceFill(['support_access_until' => now()->addDays(3)])->save();
    $link = startSupportLink($this, $this->a->company);
    Auth::guard('web')->logout();

    $this->get($link)->assertRedirect($this->a->url('/dashboard'));
    $this->assertAuthenticatedAs($this->a->admin, 'web');

    $start = supportLog($this->a->company, 'support_start')->sole();
    expect($start->detail)->toContain('Sara Support')->toContain('lecture seule')
        // Not the Administrateur's own sign-in, nor the company's activity.
        ->and($this->a->admin->fresh()->last_login_at)->toBeNull();

    $this->get($this->a->url('/dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('support.name', 'Sara Support'));
    // The banner stays right on the page that manages the access.
    $this->get($this->a->url('/admin/privacy'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('support.name', 'Sara Support')
        ->has('support.expires_at')
        ->has('supportAccess.until'));
    expect($this->a->company->fresh()->last_active_at)->toBeNull();

    // What support looks at is logged in its name.
    $this->get($this->a->url('/admin/users/'.$this->a->employee->id))->assertOk();
    expect(supportLog($this->a->company, 'view_file')->sole()->detail)->toBe('Par le support : Sara Support');

    // Read-only: nothing can be changed.
    $this->post($this->a->url('/admin/privacy/support'), ['days' => 7])->assertRedirect()->assertSessionHas('error');
    $this->postJson($this->a->url('/admin/privacy/support'), ['days' => 7])->assertForbidden();
    $this->delete($this->a->url('/admin/privacy/support'))->assertSessionHas('error');
    expect($this->a->company->fresh()->support_access_until->isFuture())->toBeTrue()
        ->and(supportLog($this->a->company, 'support_allow'))->toHaveCount(0);

    // Nor can everything be downloaded at once (its protected fields are in clear).
    $this->get($this->a->url('/admin/abonnement/export'))->assertForbidden();
    expect(supportLog($this->a->company, 'company_export'))->toHaveCount(0);

    // The link works once.
    $this->post($this->a->url('/support/quitter'))->assertRedirect(route('platform.companies.show', $this->a->company));
    expect(route('platform.companies.show', $this->a->company))->toBe(CompanyHost::adminUrl('/entreprises/'.$this->a->company->id));
    $this->assertGuest('web');
    expect(supportLog($this->a->company, 'support_end')->sole()->detail)->toContain('Quittée par le support');
    $this->get($link)->assertNotFound();
});

test('a support visit ends after an hour, or when the company withdraws its permission', function () {
    $this->a->company->forceFill(['support_access_until' => now()->addDays(3)])->save();

    $this->get(startSupportLink($this, $this->a->company));
    $this->travel(61)->minutes();
    $this->get($this->a->url('/dashboard'))->assertRedirect($this->a->url('/login'));
    $this->assertGuest('web');
    expect(supportLog($this->a->company, 'support_end')->last()->detail)->toContain('Durée écoulée');

    $this->get(startSupportLink($this, $this->a->company));
    $this->get($this->a->url('/dashboard'))->assertOk();
    $this->a->company->forceFill(['support_access_until' => null])->save();
    $this->get($this->a->url('/dashboard'))->assertRedirect($this->a->url('/login'));
    expect(supportLog($this->a->company, 'support_end')->last()->detail)->toContain('Accès retiré');
});

test('a link only opens the company it was made for', function () {
    $this->a->company->forceFill(['support_access_until' => now()->addDays(3)])->save();
    $this->b->company->forceFill(['support_access_until' => now()->addDays(3)])->save();
    $link = startSupportLink($this, $this->a->company);

    $token = substr($link, strrpos($link, '/') + 1);
    $this->get($this->b->url('/support/'.$token))->assertNotFound();
    $this->assertGuest('web');
    expect(supportLog($this->b->company, 'support_start'))->toHaveCount(0);
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('the Administrateur sees who looked and when in the access log', function () {
    $this->a->company->forceFill(['support_access_until' => now()->addDays(3)])->save();
    $this->get(startSupportLink($this, $this->a->company));
    $this->post($this->a->url('/support/quitter'));

    $this->actingAs($this->a->admin)->get($this->a->url('/admin/privacy/log?action=support_start'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('entries.total', 1)
        ->where('entries.data.0.action', 'Consultation par le support de la plateforme')
        ->where('entries.data.0.detail', fn (string $detail) => str_contains($detail, 'Sara Support'))
        ->where('entries.data.0.at', fn (string $at) => $at !== ''));
});
