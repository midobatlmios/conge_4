<?php

use App\Enums\AttestationStatus;
use App\Enums\Role;
use App\Http\Middleware\EnforceDemoReadOnly;
use App\Models\Attestation;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\JobOffer;
use App\Models\PersonalDataAccess;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SingleAddress;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/*
 * Every company on one address (a host without subdomains): the account that
 * signs in chooses the company, public links name theirs, and the platform
 * administration is at /plateforme. The isolation tests also run in this mode
 * (CI: APP_SINGLE_ADDRESS=true).
 */

uses(RefreshDatabase::class, TwoCompanies::class, SingleAddress::class);

beforeEach(function () {
    foreach ([[$this->a, 'Atlas Distribution', '#1D4E89'], [$this->b, 'Bennani Textile', '#0F766E']] as [$people, $name, $color]) {
        app(CurrentCompany::class)->run($people->company, fn () => CompanySetting::updateOrCreate([], ['name' => $name, 'brand_color' => $color]));
    }
});

/** Opens $path as a browser does: signed-in people come from the session, not from the previous request. */
function browse(string $path, string $method = 'get', array $data = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->{$method}($path, ...($method === 'get' ? [] : [$data]));
}

function signIn(User $user): TestResponse
{
    return browse('/login', 'post', ['email' => $user->email, 'password' => 'password']);
}

function publishOffer(CompanyPeople $people, string $title): JobOffer
{
    return app(CurrentCompany::class)->run($people->company, fn () => JobOffer::create([
        'title' => $title, 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now(),
    ]));
}

function signInToPlatform(): void
{
    PlatformAdmin::firstOrCreate(['email' => 'owner@platform.test'], ['name' => 'Sara Support', 'password' => 'a-long-password']);
    browse('/plateforme/login', 'post', ['email' => 'owner@platform.test', 'password' => 'a-long-password'])->assertSessionHasNoErrors();
}

test('a *.laravel.cloud address needs no setting, a domain of its own keeps subdomains', function (string $domain, mixed $setting, bool $single) {
    config(['app.domain' => $domain, 'app.single_address' => $setting]);

    expect(CompanyHost::single())->toBe($single);
})->with([
    'laravel cloud' => ['conge-4-production.laravel.cloud', null, true],
    'laravel cloud, left empty' => ['conge-4-production.laravel.cloud', '', true],
    'own domain' => ['conge.ma', null, false],
    'own domain, asked for' => ['conge.ma', true, true],
    'laravel cloud, refused' => ['conge-4-production.laravel.cloud', false, false],
]);

test('one sign-in page: the account opens its own company, and only it', function () {
    // Nobody signed in: the app's name, no company's.
    $this->assertCannotSee(browse('/login')->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('singleAddress', true)), 'Atlas Distribution', 'Bennani Textile');

    foreach ([[$this->a, 'Atlas Distribution', $this->b], [$this->b, 'Bennani Textile', $this->a]] as [$people, $name, $others]) {
        signIn($people->hr)->assertSessionHasNoErrors()->assertRedirect('/dashboard');

        $users = browse('/admin/users')->assertInertia(fn (Assert $page) => $page->where('brand.name', $name)->where('auth.user.email', $people->hr->email));
        $this->assertStringContainsString($people->employee->email, json_encode($users->inertiaPage()['props']));
        $this->assertCannotSee($users, $others->employee->email, $others->hr->email);
        browse('/admin/users/'.$others->employee->id)->assertNotFound();

        browse('/logout', 'post')->assertRedirect('/');
        browse('/dashboard')->assertRedirect('/login');
    }

    browse('/login', 'post', ['email' => $this->b->hr->email, 'password' => 'faux'])->assertSessionHasErrors('email');
    $this->b->hr->forceFill(['deactivated_at' => now()])->save();
    signIn($this->b->hr)->assertSessionHasErrors('email');
    browse('/dashboard')->assertRedirect('/login');
});

test('what someone creates goes to their own company', function () {
    signIn($this->b->admin);
    browse('/admin/departments', 'post', ['name' => 'Tissage'])->assertSessionHasNoErrors();

    expect(Department::withoutGlobalScopes()->where('name', 'Tissage')->sole()->company_id)->toBe($this->b->company->id);
});

test('after signing in, people reach the page they asked for', function () {
    browse('/demandes?annee=2026')->assertRedirect('/login');
    signIn($this->b->employee)->assertRedirect('/demandes?annee=2026');
});

test('the public site is for visitors, "/" is the app for people signed in', function () {
    browse('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Site/Home'));
    signIn($this->a->employee);
    browse('/')->assertRedirect('/dashboard');

    // The platform's own pages know nobody, and keep them signed in.
    browse('/securite')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user', null)->where('brand.name', null));
    browse('/dashboard')->assertOk();
});

test('no page open to visitors breaks without a company', function () {
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || ! in_array('web', $route->gatherMiddleware(), true)) {
            continue;
        }
        $path = '/'.ltrim(preg_replace('~\{[^}]+\}~', '1', $route->uri()), '/');
        $response = browse($path);
        $checked++;

        expect($response->getStatusCode())->toBeIn([200, 302, 403, 404], "{$path} → {$response->getStatusCode()}");
        $this->assertStringNotContainsString('Atlas Distribution', (string) $response->baseResponse->getContent(), "{$path} names a company");
    }

    expect($checked)->toBeGreaterThan(100);
});

test('a careers page is named by its link, and never mixes two companies', function () {
    Storage::fake('uploads');
    Notification::fake();
    $offerA = publishOffer($this->a, 'Responsable logistique');
    $offerB = publishOffer($this->b, 'Couturière');
    [$atA, $atB] = ['?espace='.$this->a->company->slug, '?espace='.$this->b->company->slug];

    $list = browse('/carrieres'.$atB)->assertOk()->assertInertia(fn (Assert $page) => $page->where('brand.name', 'Bennani Textile')->where('offers.0.url', "/carrieres/{$offerB->slug}{$atB}"));
    $this->assertCannotSee($list, 'Responsable logistique', 'Atlas Distribution');
    browse("/carrieres/{$offerA->slug}{$atB}")->assertNotFound();
    browse('/carrieres')->assertNotFound();
    browse('/carrieres?espace=inconnue')->assertNotFound();
    browse('/carrieres?espace[]='.$this->b->company->slug)->assertNotFound();

    // An application reaches the company of the link, whoever is signed in here.
    signIn($this->a->hr);
    browse("/carrieres/{$offerB->slug}{$atB}", 'post', [
        'name' => 'Yasmine', 'email' => 'y@example.test', 'consent' => '1', 'cv' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'),
    ])->assertSessionHas('success');
    expect(Candidate::withoutGlobalScopes()->sole()->company_id)->toBe($this->b->company->id);

    // On another company's page they are a visitor; on their own, the link is completed so it can be shared.
    browse('/carrieres'.$atB)->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
    browse('/carrieres')->assertRedirect('/carrieres'.$atA);
    browse("/carrieres/{$offerA->slug}")->assertRedirect("/carrieres/{$offerA->slug}{$atA}");
    browse('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user.email', $this->a->hr->email));
});

test('an attestation code opens its own company, an unknown one says so', function () {
    $attestation = app(CurrentCompany::class)->run($this->b->company, fn () => tap((new Attestation)->forceFill([
        'user_id' => $this->b->employee->id, 'type' => 'travail', 'status' => AttestationStatus::Issued, 'number' => 'ATT-1', 'verification_code' => 'abcdefghjkmnpqrs',
        'issued_at' => now(), 'snapshot' => ['company' => ['name' => 'Bennani Textile'], 'employee' => ['name' => 'Karim Tazi']],
    ]))->save());

    browse(parse_url($attestation->verificationUrl(), PHP_URL_PATH))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('attestation.company', 'Bennani Textile')->where('brand.name', 'Bennani Textile'));
    browse('/verifier/zzzz-zzzz-zzzz-zzzz')->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('attestation', null)->where('brand.name', null));

    signIn($this->a->hr);
    browse('/verifier/abcd-efgh-jkmn-pqrs')->assertOk();
    browse('/verifier/zzzz-zzzz-zzzz-zzzz')->assertNotFound();
});

test('a password reset works from the common page and tells nothing about who has an account', function () {
    Notification::fake();
    $status = browse('/forgot-password', 'post', ['email' => $this->b->employee->email])->assertSessionHasNoErrors()->getSession()->get('status');
    browse('/forgot-password', 'post', ['email' => 'personne@example.test'])->assertSessionHasNoErrors()->assertSessionHas('status', $status);
    browse('/forgot-password', 'post', ['email' => ['x']])->assertSessionHasErrors('email');

    $url = null;
    Notification::assertSentTo($this->b->employee, ResetPassword::class, function (ResetPassword $notification) use (&$url) {
        $url = $notification->toMail($this->b->employee)->actionUrl;

        return true;
    });
    $this->assertCannotSee(browse($url)->assertOk(), 'Bennani Textile');

    $new = 'Un-nouveau-mot-de-passe-2026';
    browse('/reset-password', 'post', ['token' => basename(parse_url($url, PHP_URL_PATH)), 'email' => $this->b->employee->email, 'password' => $new, 'password_confirmation' => $new])
        ->assertSessionHasNoErrors()->assertRedirect('/login');
    browse('/login', 'post', ['email' => $this->b->employee->email, 'password' => $new])->assertRedirect('/dashboard');
});

test('sign-up asks for no address and lands in the new space, once', function () {
    Notification::fake();
    $signUp = fn (string $company, string $email) => test()->post('/creer-mon-espace', [
        'company_name' => $company, 'name' => 'Karim Tazi', 'email' => $email, 'password' => 'Un-mot-de-passe-sûr-2026', 'password_confirmation' => 'Un-mot-de-passe-sûr-2026',
        'billing_cycle' => 'monthly', 'terms' => '1', 'privacy' => '1',
    ], ['X-Inertia' => 'true']);

    $welcome = $signUp('Atelier Fès', 'un@example.test')->assertStatus(409)->headers->get('X-Inertia-Location');
    $signUp('Atelier Fès', 'deux@example.test')->assertStatus(409);
    $signUp('Démo', 'trois@example.test')->assertStatus(409);
    $signUp('شركة النور', 'quatre@example.test')->assertStatus(409);

    $slugs = Company::query()->whereNotIn('id', [$this->a->company->id, $this->b->company->id])->orderBy('id')->pluck('slug');
    expect($slugs[0])->toBe('atelier-fes')->and($slugs[1])->toBe('atelier-fes-2')->and($slugs[2])->toBe('demo-2')
        ->and($slugs[3])->toMatch('/^[a-z0-9-]{3,40}$/');

    browse($welcome)->assertRedirect('/verify-email');
    browse('/verify-email')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'un@example.test')->where('brand.name', 'Atelier Fès'));

    browse('/logout', 'post');
    browse($welcome)->assertNotFound();
    browse('/bienvenue/'.str_repeat('x', 48))->assertNotFound();
});

test('the demo opens from the home page, stays read-only, and does not get in the way of signing in', function () {
    browse('/essayer/rh')->assertNotFound();
    $demo = Company::create(['name' => 'Démo Atlas', 'slug' => CompanyHost::DEMO, 'status' => Company::DEMO]);
    $rh = User::factory()->forCompany($demo)->create(['role' => Role::Hr, 'email' => 'rh@demo-atlas.test']);

    $door = parse_url(browse('/')->inertiaPage()['props']['demoUrl'], PHP_URL_PATH);
    browse($door)->assertRedirect('/dashboard');
    browse('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.user.email', $rh->email)->where('demo.company', 'Démo Atlas'));
    $this->assertCannotSee(browse('/admin/users'), $this->a->employee->email, $this->b->employee->email);
    browse('/admin/departments', 'post', ['name' => 'x'])->assertSessionHas('error', EnforceDemoReadOnly::MESSAGE);

    // The visitor goes back to the site, then signs in with a real account.
    browse('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Site/Home')->where('demo', null));
    browse('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('demo', null));
    browse('/forgot-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password'));
    browse('/reset-password/jeton?invitation=1&email=x@example.test')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/reset-password'));
    signIn($this->a->employee)->assertRedirect('/dashboard');
    browse('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.user.email', $this->a->employee->email)->where('demo', null));
});

test('the administration is at /plateforme, for platform admins only', function () {
    browse('/plateforme')->assertRedirect('/plateforme/login');
    browse('/plateforme/inconnue')->assertNotFound();

    // A company's Administrateur is nobody there, even signed in.
    signIn($this->a->admin);
    browse('/plateforme/entreprises')->assertRedirect('/plateforme/login');
    browse('/plateforme/login', 'post', ['email' => $this->a->admin->email, 'password' => 'password'])->assertSessionHasErrors('email');
    browse('/logout', 'post');

    // A platform admin is nobody in the companies.
    signInToPlatform();
    browse('/plateforme/entreprises')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user', null)->where('platformAdmin.email', 'owner@platform.test'));
    browse('/dashboard')->assertRedirect('/login');
    browse('/admin/users')->assertRedirect('/login');
    browse('/login', 'post', ['email' => 'owner@platform.test', 'password' => 'a-long-password'])->assertSessionHasErrors('email');
});

test('both sign-ins share the browser without mixing', function () {
    // Each sign-in forgets a page asked for on the other side.
    browse('/dashboard')->assertRedirect('/login');
    PlatformAdmin::create(['email' => 'owner@platform.test', 'name' => 'Sara Support', 'password' => 'a-long-password']);
    browse('/plateforme/login', 'post', ['email' => 'owner@platform.test', 'password' => 'a-long-password'])->assertRedirect('/plateforme');
    browse('/plateforme/logout', 'post');
    browse('/plateforme/entreprises')->assertRedirect('/plateforme/login');
    signIn($this->a->hr)->assertRedirect('/dashboard');

    // Signed in to both: each page sees its own.
    signInToPlatform();
    browse('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.user.email', $this->a->hr->email)->where('platformAdmin', null));
    browse('/plateforme')->assertInertia(fn (Assert $page) => $page->where('auth.user', null)->where('platformAdmin.email', 'owner@platform.test'));
});

test('a support visit starts and ends in the administration, read-only and logged', function () {
    $log = fn (string $action) => app(CurrentCompany::class)->run($this->a->company, fn () => PersonalDataAccess::where('action', $action)->orderBy('id')->pluck('detail')->all());
    $this->a->company->forceFill(['support_access_until' => now()->addDays(3)])->save();
    signInToPlatform();

    $visit = fn () => parse_url(browse("/plateforme/entreprises/{$this->a->company->id}/support", 'post')->headers->get('Location'), PHP_URL_PATH);
    browse($link = $visit())->assertRedirect('/dashboard');
    browse('/dashboard')->assertInertia(fn (Assert $page) => $page->where('support.name', 'Sara Support')->where('auth.user.email', $this->a->admin->email));
    browse('/admin/departments', 'post', ['name' => 'x'])->assertSessionHas('error');

    // The administration still answers meanwhile, and the visit goes on.
    browse('/plateforme/entreprises')->assertOk();
    browse('/dashboard')->assertOk();
    browse('/support/quitter', 'post')->assertRedirect('/plateforme/entreprises/'.$this->a->company->id);
    browse('/plateforme/entreprises/'.$this->a->company->id)->assertOk();
    browse('/dashboard')->assertRedirect('/login');
    browse($link)->assertNotFound();

    // Leaving the administration ends a visit still open.
    browse($visit());
    browse('/plateforme/logout', 'post')->assertRedirect('/plateforme/login');
    browse('/dashboard')->assertRedirect('/login');
    expect($log('support_start'))->toHaveCount(2)->and($log('support_end'))->toHaveCount(2)
        ->and($log('support_end')[1])->toContain('Déconnexion du support')->toContain('Sara Support');
});

test('the logo and the app icons name their company: browsers and caches keep them by address', function () {
    Storage::fake('uploads');
    signIn($this->a->hr);
    browse('/admin/company/logo', 'post', ['logo' => UploadedFile::fake()->image('a.png', 120, 60)])->assertSessionHasNoErrors();
    $space = 'espace='.$this->a->company->slug;

    $page = browse('/dashboard')->assertOk()->assertSee('/manifest.webmanifest?'.$space, false)->assertSee('/app-icon/apple.png?'.$space, false);
    $logo = $page->inertiaPage()['props']['brand']['logo'];
    expect($logo)->toContain($space);
    browse('/logout', 'post');

    // Fetched without the session.
    browse($logo)->assertOk();
    browse('/brand/logo')->assertNotFound();
    expect(browse('/manifest.webmanifest?'.$space)->assertOk()->json('name'))->toBe('Atlas Distribution')
        ->and(browse('/manifest.webmanifest?'.$space)->json('icons.0.src'))->toContain($space)
        ->and(browse('/manifest.webmanifest')->assertOk()->json('name'))->toBe(config('app.name'))
        ->and(browse('/app-icon/192.png?'.$space)->getContent())->not->toBe(browse('/app-icon/192.png?espace='.$this->b->company->slug)->getContent());
});

test('a suspended company only sees that it is, a closed one has no public page left', function () {
    signIn($this->a->employee);
    $this->a->company->suspend();
    browse('/dashboard')->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('CompanySuspended'));
    browse('/')->assertForbidden();
    browse('/logout', 'post')->assertRedirect('/');
    browse('/')->assertOk();

    signIn($this->b->employee)->assertRedirect('/dashboard');
    browse('/dashboard')->assertOk();

    $this->a->company->forceFill(['status' => Company::CLOSED])->save();
    browse('/carrieres?espace='.$this->a->company->slug)->assertNotFound();
});
