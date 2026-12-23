<?php

use App\Models\AttendanceRecord;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Demande;
use App\Models\JobOffer;
use App\Models\PlatformAdmin;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TwoCompanies;

/*
 * 8.30: one company on the platform (usage per module, sign-in figures),
 * suspend / reactivate, and the "compte suspendu" page on its space.
 */

uses(RefreshDatabase::class, TwoCompanies::class);

function companyAdminUrl(Company $company, string $suffix = ''): string
{
    return CompanyHost::adminUrl('/entreprises/'.$company->id.$suffix);
}

function actAsPlatformAdmin(): void
{
    Auth::guard('platform')->setUser(PlatformAdmin::create(['name' => 'Owner', 'email' => 'owner@platform.test', 'password' => 'a-long-password']));
}

test('only platform admins open a company or suspend it', function () {
    $login = CompanyHost::adminUrl('/login');

    $this->get(companyAdminUrl($this->a->company))->assertRedirect($login);
    $this->actingAs($this->a->admin)->get(companyAdminUrl($this->a->company))->assertRedirect($login);
    $this->actingAs($this->a->admin)->post(companyAdminUrl($this->a->company, '/suspendre'))->assertRedirect($login);

    expect($this->a->company->fresh()->isSuspended())->toBeFalse();
});

test('the company page counts usage per month and sign-ins, for that company only', function () {
    $this->travelTo(now()->startOfMonth()->addDays(10)->setTime(12, 0));

    app(CurrentCompany::class)->run($this->a->company, function () {
        foreach ([now(), now(), now()->subMonthNoOverflow()] as $at) {
            Demande::create(['user_id' => $this->a->employee->id, 'date_demande' => $at->toDateString(), 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-04', 'type_conge' => 'annuel', 'etat' => 'en attente'])
                ->forceFill(['created_at' => $at])->save();
        }
        AttendanceRecord::create(['user_id' => $this->a->employee->id, 'date' => now()->toDateString(), 'clock_in' => '08:30']);
        $offer = JobOffer::create(['title' => 'Offre A', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()]);
        Candidate::create(['job_offer_id' => $offer->id, 'name' => 'Candidat A', 'email' => 'candidat@a.test', 'stage' => 'new']);
    });
    // Company B's activity is not counted in A's.
    app(CurrentCompany::class)->run($this->b->company, fn () => Demande::create(['user_id' => $this->b->employee->id, 'date_demande' => now()->toDateString(), 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-04', 'type_conge' => 'annuel', 'etat' => 'en attente']));

    // A real sign-in records last_login_at.
    $this->post($this->a->url('/login'), ['email' => $this->a->hr->email, 'password' => 'password']);
    $this->a->admin->forceFill(['last_login_at' => now()->subDays(40)])->save();
    $this->a->employee->forceFill(['deactivated_at' => now()])->save();
    Auth::guard('web')->logout();

    actAsPlatformAdmin();
    $response = $this->get(companyAdminUrl($this->a->company))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Platform/Company')
        ->where('company.slug', $this->a->company->slug)
        ->where('users.accounts', 3)
        ->where('users.active_employees', 2)
        ->where('users.signed_in_recently', 1)
        ->where('users.last_login_at', fn (?string $at) => $at !== null)
        ->has('usage.months', 6)
        ->where('usage.months.5', now()->format('Y-m'))
        ->where('usage.modules.0.label', 'Demandes de congé')
        ->where('usage.modules.0.counts', [0, 0, 0, 0, 1, 2])
        ->where('usage.modules.0.total', 3)
        ->where('usage.modules.1.total', 1)
        ->where('usage.modules.4.total', 1));

    // Counts only: nobody's name or e-mail.
    foreach ([$this->a->admin, $this->a->hr, $this->a->employee] as $user) {
        $response->assertDontSee($user->email)->assertDontSee($user->name);
    }
    $response->assertDontSee('Candidat A');

    $this->get(companyAdminUrl($this->b->company))->assertInertia(fn (Assert $page) => $page->where('usage.modules.0.total', 1));
    $this->get(CompanyHost::adminUrl('/entreprises/999'))->assertNotFound();
});

test('a suspended company sees "compte suspendu" everywhere, then gets its space back', function () {
    actAsPlatformAdmin();
    $this->post(companyAdminUrl($this->a->company, '/suspendre'))->assertRedirect()->assertSessionHas('success');

    $company = $this->a->company->fresh();
    expect($company->isSuspended())->toBeTrue()->and($company->suspended_at)->not->toBeNull();

    // Guests and signed-in users, any page; JSON too.
    $suspended = fn (Assert $page) => $page->component('CompanySuspended');
    $this->get($this->a->url('/carrieres'))->assertForbidden()->assertInertia($suspended);
    if (! CompanyHost::single()) {
        $this->get($this->a->url('/login'))->assertForbidden()->assertInertia($suspended);
    }
    $this->actingAs($this->a->admin)->get($this->a->url('/dashboard'))->assertForbidden()->assertInertia($suspended);
    $this->actingAs($this->a->employee)->get($this->a->url('/demandes'))->assertForbidden()->assertInertia($suspended);
    $this->actingAs($this->a->employee)->getJson($this->a->url('/notifications'))->assertForbidden();
    $this->actingAs($this->a->hr)->post($this->a->url('/logout'))->assertRedirect();

    // Company B is not affected, and suspending doesn't count as activity.
    $this->actingAs($this->b->admin)->get($this->b->url('/dashboard'))->assertOk();
    expect($company->fresh()->last_active_at)->toBeNull();

    // Suspending twice is refused; reactivating gives the space back.
    $this->post(companyAdminUrl($this->a->company, '/suspendre'))->assertStatus(409);
    $this->post(companyAdminUrl($this->a->company, '/reactiver'))->assertRedirect();
    expect($this->a->company->fresh())->status->toBe(Company::ACTIVE)->suspended_at->toBeNull();

    $this->actingAs($this->a->admin)->get($this->a->url('/dashboard'))->assertOk();
});

test('reminders skip a suspended company', function () {
    $this->a->company->suspend();

    $this->artisan('reminders:send')->expectsOutputToContain('Société B')->doesntExpectOutputToContain($this->a->company->name)->assertSuccessful();
});
