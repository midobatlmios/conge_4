<?php

use App\Enums\Role;
use App\Models\Company;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\SupportSession;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function securityRules(array $rules, int $company = Company::FIRST): void
{
    Company::findOrFail($company)->forceFill(['security_settings' => $rules])->save();
}

/** Two-step sign-in on; returns the recovery codes. */
function withTwoFactor(User $user): array
{
    app(TwoFactor::class)->begin($user);
    $codes = app(TwoFactor::class)->confirm($user, Totp::code($user->two_factor_secret, Totp::step()));
    test()->travel(2)->minutes();

    return $codes;
}

function codeOf(User $user): string
{
    return Totp::code($user->fresh()->two_factor_secret, Totp::step());
}

function login(User $user, string $password = 'password', array $more = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->post('/login', ['email' => $user->email, 'password' => $password, ...$more]);
}

test('codes match the RFC 6238 test vectors', function (int $time, string $code) {
    // "12345678901234567890" in base32.
    expect(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv($time, 30)))->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']]);

test('setting up: password, QR code, first code, then the recovery codes once', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->post('/settings/two-factor', ['password' => 'faux'])->assertSessionHasErrors('password');
    expect($user->fresh()->two_factor_secret)->toBeNull();

    $this->post('/settings/two-factor', ['password' => 'password'])->assertRedirect('/settings/two-factor');
    $this->get('/settings/two-factor')->assertInertia(fn (Assert $page) => $page->component('settings/two-factor')
        ->where('enabled', false)->where('setup.qr', fn (string $qr) => str_starts_with($qr, 'data:image/png')));

    // Not on before a first right code: signing in is unchanged.
    $this->post('/settings/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($user->fresh()->hasTwoFactor())->toBeFalse();

    $this->post('/settings/two-factor/confirm', ['code' => codeOf($user)])->assertSessionHasNoErrors();
    $this->get('/settings/two-factor')->assertInertia(fn (Assert $page) => $page->where('enabled', true)->where('setup', null)->has('recoveryCodes', 8));
    $this->get('/settings/two-factor')->assertInertia(fn (Assert $page) => $page->where('recoveryCodes', null)->where('codesLeft', 8));
});

test('signing in asks for the code, and is a guest until it is right', function () {
    $user = User::factory()->create();
    withTwoFactor($user);

    login($user)->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/two-factor-challenge')->assertInertia(fn (Assert $page) => $page->component('auth/two-factor-challenge')->where('auth.user', null));

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $code = codeOf($user);
    $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);

    // The same code never works twice.
    $this->post('/logout');
    login($user);
    $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('the challenge needs a right password first, and expires', function () {
    $user = User::factory()->create();
    withTwoFactor($user);

    $this->get('/two-factor-challenge')->assertRedirect('/login');
    login($user, 'faux')->assertSessionHasErrors('email');
    $this->post('/two-factor-challenge', ['code' => codeOf($user)])->assertRedirect('/login');
    $this->assertGuest();

    login($user);
    $this->travel(11)->minutes();
    $this->post('/two-factor-challenge', ['code' => codeOf($user)])->assertRedirect('/login');
    $this->assertGuest();

    // Deactivated between the two steps.
    login($user);
    $user->forceFill(['deactivated_at' => now()])->save();
    $this->post('/two-factor-challenge', ['code' => codeOf($user)])->assertRedirect('/login');
    $this->assertGuest();
});

test('a recovery code works once, however it is typed', function () {
    $user = User::factory()->create();
    [$code] = withTwoFactor($user);

    login($user);
    $this->post('/two-factor-challenge', ['code' => strtolower(str_replace('-', ' ', $code))])->assertRedirect('/dashboard');
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);

    $this->post('/logout');
    login($user);
    $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('too many wrong codes lock the second step, and starting again does not help', function () {
    $user = User::factory()->create();
    withTwoFactor($user);

    login($user);
    foreach (range(1, 5) as $ignored) {
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    }
    login($user);
    $this->post('/two-factor-challenge', ['code' => codeOf($user)])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->travel(16)->minutes();
    login($user);
    $this->post('/two-factor-challenge', ['code' => codeOf($user)])->assertRedirect('/dashboard');
});

test('an account locks after the company\'s number of tries, from any address, unknown e-mails too', function () {
    securityRules(['max_attempts' => 3, 'lockout_minutes' => 30]);
    $user = User::factory()->create();
    $unknown = User::factory()->make(['email' => 'personne@example.test']);

    foreach ([$user, $unknown] as $account) {
        foreach (range(1, 3) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"]);
            login($account, 'faux')->assertSessionHasErrors(['email' => __('auth.failed')]);
        }
        login($account)->assertSessionHasErrors(['email' => __('auth.throttle_minutes', ['minutes' => 30])]);
    }
    $this->assertGuest();

    // Someone else is not concerned.
    $other = User::factory()->create();
    login($other)->assertSessionHasNoErrors();
    $this->post('/logout');

    $this->travel(31)->minutes();
    login($user)->assertRedirect('/dashboard');
});

test('a new password given by HR ends the lock', function () {
    securityRules(['max_attempts' => 3, 'lockout_minutes' => 60]);
    $user = User::factory()->create();
    foreach (range(1, 3) as $ignored) {
        login($user, 'faux');
    }
    login($user)->assertSessionHasErrors('email');

    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->put("/admin/users/{$user->id}/reset-password", ['password' => 'nouveau-mdp', 'password_confirmation' => 'nouveau-mdp'])->assertSessionHasNoErrors();
    $this->post('/logout');
    login($user, 'nouveau-mdp')->assertRedirect('/dashboard');
});

test('every form that sets a password follows the company\'s rules', function () {
    securityRules(['password_min_length' => 12, 'password_mixed' => true]);
    $admin = User::factory()->create(['role' => Role::Admin]);
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);
    $pair = fn (string $password) => ['password' => $password, 'password_confirmation' => $password];

    foreach (['Court1', 'toutenminuscules1', 'SansAucunChiffre'] as $weak) {
        $this->actingAs($user)->put('/settings/password', ['current_password' => 'password', ...$pair($weak)])->assertSessionHasErrors('password');
        $this->actingAs($admin)->put("/admin/users/{$user->id}/reset-password", $pair($weak))->assertSessionHasErrors('password');
        $this->actingAs($admin)->post('/admin/users', ['name' => 'N', 'email' => 'n@example.test', 'role' => 'user', 'password' => $weak])->assertSessionHasErrors('password');
        $this->post('/logout');
        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, ...$pair($weak)])->assertSessionHasErrors('password');
    }

    $this->post('/reset-password', ['token' => $token, 'email' => $user->email, ...$pair('AssezLong2027')])->assertSessionHasNoErrors();
    expect(Hash::check('AssezLong2027', $user->fresh()->password))->toBeTrue();
});

test('an expired password must be replaced before anything else, by a different one', function () {
    $user = User::factory()->create();
    $this->travel(91)->days();
    $this->actingAs($user)->get('/dashboard')->assertOk();

    securityRules(['password_expiry_days' => 90]);
    $this->get('/dashboard')->assertRedirect('/settings/password');
    $this->getJson('/demandes')->assertForbidden();
    $this->get('/settings/password')->assertInertia(fn (Assert $page) => $page->where('expired', true));

    $change = fn (string $password) => $this->put('/settings/password', ['current_password' => 'password', 'password' => $password, 'password_confirmation' => $password]);
    $change('password')->assertSessionHasErrors('password');
    $change('un-autre-mdp')->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertOk();
});

test('a reset link cannot put an expired password back', function () {
    securityRules(['password_expiry_days' => 90]);
    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);
    $reset = fn (string $token, string $password) => $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => $password, 'password_confirmation' => $password]);

    // A wrong link says nothing about the password.
    $reset('faux', 'password')->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('password');
    $reset($token, 'password')->assertSessionHasErrors('password');
    $reset($token, 'un-autre-mdp')->assertSessionHasNoErrors();
});

test('required for HR: those accounts set it up first and cannot turn it off', function (string $role, bool $concerned) {
    securityRules(['two_factor' => 'hr']);
    $user = User::factory()->create(['role' => Role::from($role)]);
    $this->actingAs($user);

    if (! $concerned) {
        $this->get('/dashboard')->assertOk();

        return;
    }

    $this->get('/dashboard')->assertRedirect('/settings/two-factor');
    $this->put('/admin/securite', [])->assertRedirect('/settings/two-factor');
    $this->get('/settings/two-factor')->assertOk();

    withTwoFactor($user);
    $this->actingAs($user->fresh())->get('/settings/two-factor')->assertInertia(fn (Assert $page) => $page->where('required', true));
    $this->get('/dashboard')->assertOk();
    $this->delete('/settings/two-factor', ['password' => 'password'])->assertSessionHasErrors('password');
    expect($user->fresh()->hasTwoFactor())->toBeTrue();
})->with(['admin' => ['admin', true], 'rh' => ['rh', true], 'paie' => ['paie', true], 'employee' => ['user', false]]);

test('turning it off, or making new recovery codes, asks for the password', function () {
    $user = User::factory()->create();
    [$old] = withTwoFactor($user);
    $this->actingAs($user);

    $this->post('/settings/two-factor/recovery-codes', ['password' => 'faux'])->assertSessionHasErrors('password');
    $this->post('/settings/two-factor/recovery-codes', ['password' => 'password'])->assertSessionHasNoErrors();
    expect(app(TwoFactor::class)->verify($user->fresh(), $old))->toBeFalse();

    // A working set-up is never replaced silently.
    $this->post('/settings/two-factor', ['password' => 'password'])->assertStatus(409);
    $this->delete('/settings/two-factor', ['password' => 'faux'])->assertSessionHasErrors('password');
    $this->delete('/settings/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();
    expect($user->fresh())->two_factor_secret->toBeNull()->hasTwoFactor()->toBeFalse();
});

test('HR resets it for someone who lost their phone, within its rights, and it is logged', function () {
    $user = User::factory()->create();
    $admin = User::factory()->create(['role' => Role::Admin]);
    $hr = User::factory()->create(['role' => Role::Hr]);
    withTwoFactor($user);
    withTwoFactor($admin);

    $this->actingAs($user)->delete("/admin/users/{$user->id}/two-factor")->assertForbidden();
    $this->actingAs($hr)->delete("/admin/users/{$admin->id}/two-factor")->assertForbidden();
    $this->actingAs($admin)->delete("/admin/users/{$admin->id}/two-factor")->assertForbidden();
    $this->actingAs($hr)->delete("/admin/users/{$user->id}/two-factor")->assertSessionHas('success');

    expect($user->fresh()->hasTwoFactor())->toBeFalse()
        ->and($admin->fresh()->hasTwoFactor())->toBeTrue()
        ->and(PersonalDataAccess::where('action', 'two_factor_reset')->sole())->actor_id->toBe($hr->id)->subject_id->toBe($user->id);
});

test('secrets never reach a page, and the support neither sees them nor is stopped by the rules', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    app(TwoFactor::class)->begin($admin);
    $secret = $admin->two_factor_secret;
    $this->actingAs($admin);
    expect(json_encode($this->get('/admin/users')->inertiaPage()))->not->toContain('two_factor_secret', $secret, 'two_factor_recovery_codes', 'password_changed_at');

    securityRules(['two_factor' => 'all']);
    Company::findOrFail(Company::FIRST)->forceFill(['support_access_until' => now()->addDay()])->save();
    $this->withSession([SupportSession::KEY => ['platform_admin_id' => 1, 'name' => 'Sara', 'company_id' => Company::FIRST, 'user_id' => $admin->id, 'expires_at' => now()->addHour()->toIso8601String()]]);
    $this->get('/admin/users')->assertOk();
    $this->get('/settings/two-factor')->assertInertia(fn (Assert $page) => $page->where('setup', null)->where('recoveryCodes', null));
});

test('only the Administrateur changes the rules, within limits', function () {
    $rules = ['password_min_length' => 10, 'password_mixed' => true, 'password_expiry_days' => 180, 'max_attempts' => 4, 'lockout_minutes' => 20, 'two_factor' => 'none'];

    foreach ([Role::Hr, Role::Payroll, Role::User] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->put('/admin/securite', $rules)->assertForbidden();
    }

    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    $this->put('/admin/securite', [...$rules, 'password_min_length' => 4, 'max_attempts' => 0, 'two_factor' => 'x'])
        ->assertSessionHasErrors(['password_min_length', 'max_attempts', 'two_factor']);
    $this->put('/admin/securite', $rules)->assertSessionHasNoErrors();
    $this->get('/admin/securite')->assertInertia(fn (Assert $page) => $page->component('Admin/Security')->where('policy', $rules));
    expect(PersonalDataAccess::where('action', 'security_policy')->count())->toBe(1);
});

test('the pages with a password form say what the rules are', function () {
    securityRules(['password_min_length' => 12, 'password_mixed' => true]);
    $user = User::factory()->create();
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));

    foreach (['/admin/users', "/admin/users/{$user->id}", '/settings/password'] as $page) {
        $this->get($page)->assertInertia(fn (Assert $props) => $props->where('passwordRules', ['min' => 12, 'mixed' => true]));
    }
});
