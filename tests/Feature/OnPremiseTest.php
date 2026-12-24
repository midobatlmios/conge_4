<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\OnPremise;

/*
 * T14: the app on a client's own server (APP_ON_PREMISE): one company, one
 * address, and nothing of the platform that sells it online.
 */

uses(RefreshDatabase::class, OnPremise::class);

/** What install.sh runs, after the migrations. */
function install(array $options = [])
{
    return test()->artisan('app:install', ['--company' => 'Coopérative Atlas', '--name' => 'Samira Alaoui', '--email' => 'Samira@Atlas.ma', ...$options]);
}

function installed(): User
{
    install()
        ->expectsQuestion('Son mot de passe (12 caractères minimum)', 'un-long-mot-de-passe')
        ->expectsQuestion('Confirmez le mot de passe', 'un-long-mot-de-passe')
        ->assertSuccessful();

    $admin = app(CurrentCompany::class)->run(Company::FIRST, fn () => User::sole());
    // Past the data protection notice, shown at the first sign-in.
    $admin->forceFill(['privacy_acknowledged_at' => now()])->save();

    return $admin;
}

/** An invoice from before, far past its due date. */
function overdueInvoice(): Invoice
{
    return app(CurrentCompany::class)->run(Company::FIRST, fn () => (new Invoice)->forceFill([
        'company_id' => Company::FIRST, 'number' => 'FA-2026-00001', 'company_name' => 'Coopérative Atlas', 'kind' => Invoice::MONTH, 'period_start' => today()->subMonths(4), 'period_end' => today()->subMonths(3),
        'employees' => 3, 'unit_price' => 50, 'months' => 1, 'amount' => 150, 'issued_on' => today()->subMonths(3), 'due_on' => today()->subMonths(2), 'customer' => [],
    ]));
}

test('app:install names the company and opens its first account, once', function () {
    $admin = installed();
    $company = Company::findOrFail(Company::FIRST);

    expect($company->name)->toBe('Coopérative Atlas')
        ->and($company->slug)->toBe('cooperative-atlas')
        ->and($admin->only(['name', 'email']))->toBe(['name' => 'Samira Alaoui', 'email' => 'samira@atlas.ma'])
        ->and($admin->role)->toBe(Role::Admin)
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('un-long-mot-de-passe', $admin->password))->toBeTrue();

    install()->expectsOutputToContain('déjà des comptes')->assertFailed();
    expect(app(CurrentCompany::class)->run(Company::FIRST, fn () => User::count()))->toBe(1);
});

test('app:install refuses a short password and a wrong confirmation', function () {
    install()->expectsQuestion('Son mot de passe (12 caractères minimum)', 'court')->assertFailed();
    install()
        ->expectsQuestion('Son mot de passe (12 caractères minimum)', 'un-long-mot-de-passe')
        ->expectsQuestion('Confirmez le mot de passe', 'un-autre-mot-de-passe')
        ->assertFailed();

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});

test('the address opens the sign-in page, with the company\'s name', function () {
    $admin = installed();

    $this->get('/')->assertRedirect('/login');
    $this->get('/login')->assertInertia(fn (Assert $page) => $page
        ->component('auth/login')->where('brand.name', 'Coopérative Atlas')->where('onPremise', true));
    $this->post('/login', ['email' => $admin->email, 'password' => 'un-long-mot-de-passe'])->assertRedirect();
    $this->assertAuthenticatedAs($admin);
    $this->get('/')->assertRedirect('/dashboard');
});

test('nothing of the platform answers, whoever asks', function () {
    $admin = installed();
    $paths = ['/creer-mon-espace', '/creer-mon-espace/adresse', '/conditions', '/securite', '/contact', '/guides/jours-feries-maroc', '/sitemap.xml',
        '/essayer/employe', '/plateforme', '/plateforme/login', '/admin/abonnement', '/support/abc', '/bienvenue/'.str_repeat('a', 48)];

    foreach ([null, $admin] as $visitor) {
        if ($visitor) {
            $this->actingAs($visitor);
        }
        foreach ($paths as $path) {
            expect($this->get($path)->getStatusCode())->toBe(404, $path);
        }
        foreach (['/creer-mon-espace', '/contact', '/admin/abonnement/fermeture', '/plateforme/login', '/admin/privacy/support'] as $path) {
            expect($this->post($path)->getStatusCode())->toBe(404, "POST {$path}");
        }
    }
});

test('the public pages of the company and a forgotten password still work', function () {
    Notification::fake();
    $admin = installed();

    $this->get('/carrieres')->assertOk();
    // 404 with its own page: "no such attestation".
    $this->get('/verifier/INCONNU')->assertInertia();
    $this->get('/manifest.webmanifest')->assertOk();
    $this->post('/forgot-password', ['email' => $admin->email])->assertSessionHasNoErrors();
    Notification::assertSentTimes(Illuminate\Auth\Notifications\ResetPassword::class, 1);
});

test('no invoice is made and an old one never locks the space', function () {
    $admin = installed();
    $this->travel(3)->months();
    $this->artisan('invoices:generate')->assertSuccessful();
    expect(Invoice::withoutGlobalScopes()->count())->toBe(0);

    overdueInvoice()->save();
    $this->actingAs($admin)->get('/admin/departments')->assertInertia(fn (Assert $page) => $page->where('unpaid', null));
    $this->post('/admin/departments', ['name' => 'Achats'])->assertSessionHasNoErrors()->assertSessionMissing('error');
    expect(App\Models\Department::withoutGlobalScopes()->where('name', 'Achats')->exists())->toBeTrue();

    // Online, the same invoice locks it.
    config(['app.on_premise' => false]);
    expect(Company::findOrFail(Company::FIRST)->overdueInvoice())->not->toBeNull();
});

test('the demo is never built, by the schedule or by hand', function () {
    installed();
    $this->artisan('demo:refresh')->assertSuccessful();
    expect(Company::count())->toBe(1);

    $runs = fn (string $command) => collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, $command))->filtersPass(app());
    expect($runs('demo:refresh'))->toBeFalse()
        ->and($runs('invoices:generate'))->toBeFalse()
        ->and($runs('audit:verify'))->toBeTrue()
        ->and($runs('departures:close'))->toBeTrue();
});

test('the Administrateur can still take all the data away', function () {
    $admin = installed();

    $this->actingAs($admin)->get('/admin/abonnement/export')->assertOk()->assertDownload();
});

test('a trusted proxy gives the visitor\'s address and https, another one does not', function () {
    Route::middleware('web')->get('/test-proxy', fn () => [request()->ip(), request()->isSecure()])->name('home.test-proxy');
    $ask = fn () => $this->get('/test-proxy', ['X-Forwarded-For' => '41.140.1.2', 'X-Forwarded-Proto' => 'https'])->json();

    expect($ask())->toBe(['127.0.0.1', false]);

    config(['app.trusted_proxies' => '10.0.0.5, 127.0.0.1']);
    (new App\Providers\AppServiceProvider(app()))->boot();
    expect($ask())->toBe(['41.140.1.2', true]);
    Illuminate\Http\Middleware\TrustProxies::flushState();
});

test('one address, whatever else is set', function () {
    config(['app.single_address' => false, 'app.domain' => 'rh.client.ma']);

    expect(CompanyHost::single())->toBeTrue();
});
