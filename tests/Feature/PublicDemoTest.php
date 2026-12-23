<?php

use App\Console\Commands\DemoRefresh;
use App\Enums\Role;
use App\Http\Middleware\EnforceDemoReadOnly;
use App\Models\Company;
use App\Models\User;
use App\Services\PlatformStats;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 9.5: « Essayer la démo »: a read-only demo company, rebuilt every night, no sign-up and no e-mail. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** A small demo company (demo:refresh builds the real one): an RH and an employee account. */
function demoCompany(): Company
{
    $company = Company::create(['name' => 'Atlas Distribution', 'slug' => CompanyHost::DEMO, 'status' => Company::DEMO]);

    foreach (['rh' => Role::Hr, 'employe' => Role::User] as $login => $role) {
        User::factory()->forCompany($company)->create(['role' => $role, 'email' => "{$login}@".DemoRefresh::DOMAIN, 'name' => "Démo {$login}"]);
    }

    return $company;
}

function demoUrl(Company $company, string $path): string
{
    return app(CompanyHost::class)->url($company, $path);
}

function demoUser(string $login): User
{
    return User::withoutGlobalScopes()->where('email', "{$login}@".DemoRefresh::DOMAIN)->sole();
}

test('demo:refresh builds the demo company, and only it, again each night', function () {
    Storage::fake('uploads');
    $before = User::withoutGlobalScopes()->whereIn('company_id', [$this->a->company->id, $this->b->company->id])->count();

    $this->artisan('demo:refresh')->assertSuccessful();

    $demo = Company::where('slug', CompanyHost::DEMO)->sole();
    $users = fn () => User::withoutGlobalScopes()->where('company_id', $demo->id);
    expect($demo->status)->toBe(Company::DEMO)
        ->and($demo->name)->toBe('Atlas Distribution')
        ->and($demo->setup_dismissed_at)->not->toBeNull()
        ->and($users()->count())->toBeGreaterThan(20)
        ->and($users()->whereNull('privacy_acknowledged_at')->count())->toBe(0)
        ->and($users()->where('email', 'like', '%@'.DemoRefresh::DOMAIN)->count())->toBe($users()->count());

    $count = $users()->count();
    $this->artisan('demo:refresh')->assertSuccessful();

    // Rebuilt, not added to; the other companies are as they were.
    expect($users()->count())->toBe($count)
        ->and(Company::where('status', Company::DEMO)->count())->toBe(1)
        ->and(User::withoutGlobalScopes()->whereIn('company_id', [$this->a->company->id, $this->b->company->id])->count())->toBe($before)
        ->and($this->a->company->fresh()->slug)->not->toBe('atlas');
});

test('demo:refresh never takes over a company that is not the demo', function () {
    $company = Company::create(['name' => 'Vraie entreprise', 'slug' => CompanyHost::DEMO]);
    User::factory()->forCompany($company)->create();

    $this->artisan('demo:refresh')->assertFailed();

    expect($company->fresh()->status)->toBe(Company::ACTIVE)
        ->and(User::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBe(1);
});

test('"Essayer la démo" signs in as the chosen profile, only on the demo company', function () {
    $demo = demoCompany();

    $this->get(demoUrl($demo, '/essayer/rh'))->assertRedirect(demoUrl($demo, '/dashboard'));
    $this->assertAuthenticatedAs(demoUser('rh'));

    // Switching profile signs in again as the other one.
    $this->get(demoUrl($demo, '/essayer/employe'))->assertRedirect();
    $this->assertAuthenticatedAs(demoUser('employe'));

    // A real company's space has no such door; unknown profiles neither.
    auth()->logout();
    if (! CompanyHost::single()) {
        $this->get($this->a->url('/essayer/rh'))->assertNotFound();
    }
    $this->get(demoUrl($demo, '/essayer/paie'))->assertNotFound();
    $this->assertGuest();
});

test('the demo is read-only for everyone, a real company is not', function () {
    $demo = demoCompany();
    $rh = demoUser('rh');

    $this->actingAs($rh)->from(demoUrl($demo, '/settings/profile'))
        ->patch(demoUrl($demo, '/settings/profile'), ['name' => 'Changé', 'email' => $rh->email])
        ->assertRedirect(demoUrl($demo, '/settings/profile'))
        ->assertSessionHas('error', EnforceDemoReadOnly::MESSAGE);
    expect($rh->fresh()->name)->toBe('Démo rh');

    // Reading, changing language and signing out still work.
    $this->actingAs($rh)->get(demoUrl($demo, '/dashboard'))->assertOk();
    $this->actingAs($rh)->put(demoUrl($demo, '/locale'), ['locale' => 'en'])->assertSessionMissing('error');

    // Same request in a real company: saved.
    $admin = $this->a->admin;
    $this->actingAs($admin)->patch($this->a->url('/settings/profile'), ['name' => 'Changé', 'email' => $admin->email])->assertSessionMissing('error');
    expect($admin->fresh()->name)->toBe('Changé');
});

test('no e-mail ever leaves for a demo account', function () {
    $demo = demoCompany();
    $sent = fn () => count(Mail::mailer()->getSymfonyTransport()->messages());

    Mail::raw('Rappel', fn ($message) => $message->to(demoUser('rh')->email));
    expect($sent())->toBe(0);

    Mail::raw('Rappel', fn ($message) => $message->to($this->a->employee->email));
    expect($sent())->toBe(1);
});

test('the home page offers the demo once it exists, and its sign-in page the profiles', function () {
    $home = rtrim(config('app.url'), '/').'/';
    $this->get($home)->assertInertia(fn ($page) => $page->where('demoUrl', null));

    $demo = demoCompany();

    $this->get($home)->assertInertia(fn ($page) => $page->where('demoUrl', demoUrl($demo, '/essayer/rh')));
    if (! CompanyHost::single()) { // on one address, sign-in is the same page for everyone
        $this->get(demoUrl($demo, '/login'))->assertInertia(fn ($page) => $page
            ->where('demo.company', 'Atlas Distribution')
            ->where('demo.profiles.rh', 'RH'));
    }
    $this->get($this->a->url('/login'))->assertInertia(fn ($page) => $page->where('demo', null));
});

test('the demo is not a customer: no invoice, no reminder, not in the platform\'s counts', function () {
    $before = app(PlatformStats::class)->all()['companies']['total'];
    $demo = demoCompany();

    expect(app(PlatformStats::class)->all()['companies']['total'])->toBe($before);

    $this->artisan('invoices:generate', ['--date' => today()->startOfMonth()->addMonth()->toDateString()])->assertSuccessful();
    expect(app(CurrentCompany::class)->run($demo, fn () => $demo->invoices()->count()))->toBe(0);
});
