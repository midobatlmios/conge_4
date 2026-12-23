<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\Concerns\TwoCompanies;

/* 8.25: a company signs itself up on the bare domain and starts on its own subdomain. */

uses(RefreshDatabase::class, TwoCompanies::class);

function bare(string $path): string
{
    return rtrim(config('app.url'), '/').$path;
}

/** @return array<string, mixed> */
function signUpForm(array $overrides = []): array
{
    return [
        'company_name' => 'Atelier Fès & Fils', 'slug' => 'atelier-fes', 'name' => 'Karim Tazi', 'email' => 'karim@atelier-fes.example',
        'password' => 'Un-mot-de-passe-sûr-2026', 'password_confirmation' => 'Un-mot-de-passe-sûr-2026',
        'billing_cycle' => 'yearly', 'terms' => '1', 'privacy' => '1', ...$overrides,
    ];
}

/** Signs up and returns the address the browser is sent to. */
function signUp(array $overrides = []): string
{
    $response = test()->post(bare('/creer-mon-espace'), signUpForm($overrides), ['X-Inertia' => 'true']);
    $response->assertStatus(409);

    return $response->headers->get('X-Inertia-Location');
}

test('a new company is usable end to end', function () {
    Notification::fake();

    $welcome = signUp();

    // The company, its defaults and its first Admin.
    // (On one address nobody chooses a subdomain: the slug comes from the name.)
    $company = Company::where('slug', CompanyHost::single() ? 'atelier-fes-fils' : 'atelier-fes')->sole();
    expect($company->name)->toBe('Atelier Fès & Fils')
        ->and($company->billing_cycle)->toBe('yearly')
        ->and($company->terms_accepted_at)->not->toBeNull()
        ->and($company->payroll_settings)->toBeNull();

    $admin = User::withoutGlobalScopes()->where('email', 'karim@atelier-fes.example')->sole();
    expect($admin->company_id)->toBe($company->id)
        ->and($admin->role)->toBe(Role::Admin)
        ->and($admin->hasVerifiedEmail())->toBeFalse();
    app(CurrentCompany::class)->run($company, function () {
        expect(CompanySetting::sole()->name)->toBe('Atelier Fès & Fils')
            ->and(Holiday::count())->toBeGreaterThan(0);
    });

    // The browser goes to the new subdomain, where the link signs the Admin in once.
    $host = app(CompanyHost::class);
    expect($welcome)->toStartWith($host->url($company, '/bienvenue/'));
    $this->get($welcome)->assertRedirect($host->url($company, '/verify-email'));
    $this->assertAuthenticatedAs($admin);

    // Until the address is verified, the app waits; the e-mail's link opens on the subdomain.
    $this->get($host->url($company, '/dashboard'))->assertRedirect($host->url($company, '/verify-email'));
    $verifyUrl = null;
    Notification::assertSentTo($admin, VerifyEmail::class, function (VerifyEmail $notification) use ($admin, &$verifyUrl) {
        $verifyUrl = $notification->toMail($admin)->actionUrl;

        return true;
    });
    expect($verifyUrl)->toStartWith($host->url($company, '/verify-email/'));
    $this->get($verifyUrl)->assertRedirect();
    expect($admin->fresh()->hasVerifiedEmail())->toBeTrue();

    // Then the data protection notice, like every account; then the app.
    $this->get($host->url($company, '/dashboard'))->assertRedirect($host->url($company, '/protection-des-donnees'));
    $this->post($host->url($company, '/protection-des-donnees/accept'));

    // The Admin works in their own company, which starts empty.
    $this->get($host->url($company, '/dashboard'))->assertOk();
    $this->post($host->url($company, '/admin/departments'), ['name' => 'Atelier'])->assertSessionHasNoErrors();
    expect(Department::withoutGlobalScopes()->where('name', 'Atelier')->sole()->company_id)->toBe($company->id);
    $this->assertCannotSee($this->get($host->url($company, '/admin/users')), $this->a->employee->email, $this->b->employee->email);
});

test('sign-up finishes when the confirmation e-mail cannot be sent, and it can be sent again', function () {
    $mailServer = fn (bool $up) => Mail::extend('flaky', fn () => $up ? new ArrayTransport : new class implements TransportInterface
    {
        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            throw new TransportException('Connection refused');
        }

        public function __toString(): string
        {
            return 'flaky';
        }
    });
    config(['mail.default' => 'flaky', 'mail.mailers.flaky' => ['transport' => 'flaky']]);
    $mailServer(false);

    $welcome = signUp();
    $admin = User::withoutGlobalScopes()->where('email', 'karim@atelier-fes.example')->sole();

    // Signed in to the new space, and told: no "we just sent you a link".
    $page = $this->get($welcome)->assertRedirect()->assertSessionMissing('success')->headers->get('Location');
    $this->assertAuthenticatedAs($admin);
    $status = fn (?string $expected) => $this->get($page)->assertOk()->assertInertia(fn ($p) => $p->component('auth/verify-email')->where('status', $expected));
    $status('verification-link-failed');
    // Still there on a second load: the browser makes one right after a sign-up.
    $status('verification-link-failed');

    // Still down, then back: the button says so each time, and the link works.
    $resend = str_replace('/verify-email', '/email/verification-notification', $page);
    $this->from($page)->post($resend)->assertRedirect($page);
    $status('verification-link-failed');

    Mail::forgetMailers();
    $mailServer(true);
    $this->from($page)->post($resend)->assertRedirect($page);
    $status('verification-link-sent');
    $status(null);
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);

    // Nothing opens before the address is confirmed.
    $this->get(str_replace('/verify-email', '/dashboard', $page))->assertRedirect($page);
});

test('the welcome link works once, and only on its own address', function () {
    Notification::fake();
    $welcome = signUp();

    $this->get(str_replace('atelier-fes.', $this->a->company->slug.'.', $welcome))->assertNotFound();
    // Tried elsewhere, it is spent.
    $this->get($welcome)->assertNotFound();
    $this->assertGuest();

    $this->get(preg_replace('~/bienvenue/.*~', '/bienvenue/'.str_repeat('x', 48), $welcome))->assertNotFound();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('the address is checked as the visitor types', function (string $slug, bool $available) {
    $this->getJson(bare('/creer-mon-espace/adresse?slug='.$slug))->assertOk()->assertJson(['available' => $available]);
})->with([
    'free' => ['atelier-fes', true],
    'taken' => ['societe-b', false],
    'reserved' => ['admin', false],
    'too short' => ['ab', false],
    'accents or spaces' => ['fès', false],
    'leading hyphen' => ['-atelier', false],
]);

test('sign-up refuses a taken address, a reserved word, a used e-mail and missing consent', function () {
    $this->post(bare('/creer-mon-espace'), signUpForm([
        'slug' => 'societe-b', 'email' => $this->b->employee->email, 'terms' => '', 'privacy' => '',
    ]))->assertSessionHasErrors(['slug', 'email', 'terms', 'privacy']);

    $this->post(bare('/creer-mon-espace'), signUpForm(['slug' => 'www']))->assertSessionHasErrors('slug');

    expect(Company::count())->toBe(2);
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('sign-up happens on the bare domain only', function () {
    $this->get($this->a->url('/creer-mon-espace'))->assertRedirect(bare('/creer-mon-espace'));
    $this->post($this->a->url('/creer-mon-espace'), signUpForm())->assertNotFound();
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('sign-up is rate-limited', function () {
    Notification::fake();

    foreach (range(1, 5) as $i) {
        $this->post(bare('/creer-mon-espace'), signUpForm(['slug' => 'robot-'.$i, 'email' => "robot{$i}@example.test"]));
    }

    $this->post(bare('/creer-mon-espace'), signUpForm(['slug' => 'robot-6', 'email' => 'robot6@example.test']))->assertTooManyRequests();
});

test('robots filling the hidden field create nothing', function () {
    $this->post(bare('/creer-mon-espace'), signUpForm(['website' => 'http://spam.example']))->assertStatus(422);

    expect(Company::count())->toBe(2);
});

test('the terms page opens on the bare domain', function () {
    $this->get(bare('/conditions'))->assertOk()->assertInertia(fn ($page) => $page->component('Site/Terms'));
});

test('accounts made by HR count as verified; only the sign-up Admin verifies', function () {
    $user = app(CurrentCompany::class)->run($this->a->company, fn () => User::create([
        'name' => 'Nouvel employé', 'email' => 'nouveau@example.test', 'password' => 'password', 'role' => Role::User,
    ]));

    expect($user->hasVerifiedEmail())->toBeTrue();
});
