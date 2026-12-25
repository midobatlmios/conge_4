<?php

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\ApiKeyUsage;
use App\Models\Invoice;
use App\Models\PersonalDataAccess;
use App\Models\PrivacyNotice;
use App\Models\User;
use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CallsApi;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/*
 * « Connexions API » (T7): the Administrateur connects a program, sees its key
 * once, changes or revokes it. What the key then opens: ApiAccessTest.
 */

uses(RefreshDatabase::class, TwoCompanies::class, CallsApi::class);

beforeEach(fn () => $this->travelTo('2026-12-24 09:00:00'));

/** The form as the page sends it. */
function apiKeysForm(array $changes = []): array
{
    return [
        'name' => 'Logiciel de paie', 'purpose' => 'Préparer la paie', 'provider' => 'Cabinet Alami', 'permissions' => ['employees', 'absences'],
        'expires_on' => '2027-12-24', 'cndp_authorised_on' => '', 'password' => 'password', ...$changes,
    ];
}

function apiKeysIn(CompanyPeople $side, Closure $do): mixed
{
    return app(CurrentCompany::class)->run($side->company->fresh(), $do);
}

/** Everyone of this company has read the notice in force. */
function apiKeysNoticeRead(CompanyPeople $side): void
{
    User::query()->withoutGlobalScopes()->where('company_id', $side->company->id)
        ->update(['privacy_notice_number' => $side->company->fresh()->privacy_notice_required]);
    foreach ([$side->admin, $side->hr, $side->employee] as $user) {
        $user->refresh();
    }
}

/** @return list<string> What the access log says about keys, oldest first. */
function apiKeysLog(CompanyPeople $side): array
{
    return apiKeysIn($side, fn () => PersonalDataAccess::query()->where('action', 'api_key')->oldest('id')->pluck('detail')->all());
}

// ---------------------------------------------------------------- a new key

test('a new key is shown once, after the notice to accept again, and opens the API', function () {
    $a = $this->a;
    $this->actingAs($a->admin)->get('/admin/api')->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Api')
        ->where('keys', [])->where('newKey', null)
        ->where('permissions.4', ['value' => 'reasons', 'label' => 'Motif des absences', 'description' => ApiPermission::Reasons->description()])
        ->where('limits', ['callsPerMinute' => 120, 'days' => 30, 'firstDay' => '2026-12-25', 'lastDay' => '2028-12-24', 'proposedDay' => '2027-12-24'])
        ->where('notice', ['again' => true, 'againWithReasons' => true, 'people' => 3])
        ->where('baseUrl', $a->url('/api/v1'))->where('docsUrl', $a->url('/documentation-api')));

    $this->post('/admin/api', apiKeysForm())->assertSessionHasNoErrors()->assertRedirect($a->url('/admin/api'));
    // Waiting in the session, unreadable there.
    expect(session('new_api_key.id'))->toBe(ApiKey::withoutGlobalScopes()->sole()->id)
        ->and((string) json_encode(session()->all()))->not->toContain('rhk_');

    // The company's first program: everyone reads the notice again, the Administrateur first.
    $this->get('/admin/api')->assertRedirect($a->url('/protection-des-donnees'));
    $this->get('/protection-des-donnees')->assertOk();
    $this->post('/protection-des-donnees/accept')->assertRedirect($a->url('/admin/api'));

    $response = $this->get('/admin/api')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    ['newKey' => $newKey, 'keys' => $keys] = $response->inertiaPage()['props'];
    expect($newKey['name'])->toBe('Logiciel de paie')
        ->and($newKey['text'])->toMatch('/^rhk_[a-z0-9]{10}_[A-Za-z0-9]{40}$/')
        ->and($keys)->toHaveCount(1)
        ->and($newKey['text'])->toStartWith($keys[0]['start']);
    $this->api($newKey['text'])->assertOk()->assertJsonPath('data.permissions', ['employees', 'absences'])->assertJsonPath('data.expires_on', '2027-12-24');

    // Reloaded: gone, from the page and from the session.
    $again = $this->get('/admin/api')->assertInertia(fn (Assert $page) => $page->where('newKey', null)->where('keys.0.calls', 1)->where('keys.0.failed', 0));
    [, , $secret] = explode('_', $newKey['text']);
    foreach ([$response, $again] as $page) {
        expect((string) json_encode($page->inertiaPage()['props']['keys']))->not->toContain($secret, 'secret_hash', hash('sha256', $secret));
    }
    expect(session()->has('new_api_key'))->toBeFalse()
        ->and(apiKeysLog($a))->toBe(["Clé créée : Logiciel de paie (Employés, Absences), jusqu'au 24/12/2027"])
        ->and(apiKeysLog($this->b))->toBe([]);
});

test('a new version of the app, loaded between the button and the page, does not lose the key', function () {
    $this->apiKey($this->a->company);
    apiKeysNoticeRead($this->a);
    $this->actingAs($this->a->admin)->post('/admin/api', apiKeysForm())->assertRedirect();

    $this->get('/admin/api', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'older'])->assertStatus(409);
    $this->get('/admin/api')->assertInertia(fn (Assert $page) => $page->where('newKey.name', 'Logiciel de paie')->has('newKey.text'));
    $this->get('/admin/api')->assertInertia(fn (Assert $page) => $page->where('newKey', null));
});

test('the form is checked, and the password asked', function () {
    $this->actingAs($this->a->admin);
    $wrong = [
        ['name', ''], ['name', str_repeat('a', 101)], ['purpose', ''], ['purpose', str_repeat('a', 201)], ['provider', str_repeat('a', 151)],
        ['permissions', []], ['permissions.1', ['employees', 'salaries']], ['permissions.0', [['employees']]],
        // Why people are away, but not that they are.
        ['permissions', ['employees', 'balances', 'reasons']],
        // Today, more than 24 months away, not a date.
        ['expires_on', '2026-12-24'], ['expires_on', '2028-12-25'], ['expires_on', '24/12/2027'], ['expires_on', ''],
        ['cndp_authorised_on', '2026-12-25'], ['password', 'not-it'], ['password', ''],
    ];
    foreach ($wrong as [$field, $value]) {
        $this->post('/admin/api', apiKeysForm([explode('.', $field)[0] => $value]))->assertSessionHasErrors([$field]);
    }
    expect(ApiKey::withoutGlobalScopes()->count())->toBe(0)
        ->and(session()->has('new_api_key'))->toBeFalse()
        ->and(apiKeysLog($this->a))->toBe([]);

    // As short and as long as allowed; ticked twice, kept once and in order.
    $this->post('/admin/api', apiKeysForm(['expires_on' => '2026-12-25', 'provider' => '', 'permissions' => ['reasons', 'leaves', 'leaves']]))->assertSessionHasNoErrors();
    apiKeysNoticeRead($this->a);
    $this->post('/admin/api', apiKeysForm(['expires_on' => '2028-12-24', 'cndp_authorised_on' => '2026-12-24']))->assertSessionHasNoErrors();
    [$short, $long] = ApiKey::withoutGlobalScopes()->orderBy('id')->get();
    expect($short->permissions)->toBe(['leaves', 'reasons'])
        ->and($short->provider)->toBeNull()
        ->and($short->cndp_authorised_on)->toBeNull()
        ->and($short->created_by)->toBe($this->a->admin->id)
        ->and($long->cndp_authorised_on->toDateString())->toBe('2026-12-24');
});

test('only so many keys work at once: revoked and expired ones do not count', function () {
    config(['api.max_keys' => 2]);
    $company = $this->a->company;
    $this->apiKey($company, attributes: ['name' => 'Ancienne', 'expires_on' => '2026-12-23']);
    $this->apiKey($company);
    $this->actingAs($this->a->admin);

    $this->post('/admin/api', apiKeysForm(['name' => 'Pointeuse']))->assertSessionHasNoErrors();
    $this->post('/admin/api', apiKeysForm())->assertSessionHasErrors(['name' => 'Vous avez déjà 2 clés qui fonctionnent : retirez d’abord celles qui ne servent plus.']);
    // Nor by bringing an expired one back; its name can still be corrected.
    $old = ApiKey::withoutGlobalScopes()->firstWhere('name', 'Ancienne');
    $this->put("/admin/api/{$old->id}", apiKeysForm(['permissions' => []]))->assertSessionHasErrors(['expires_on']);
    $this->put("/admin/api/{$old->id}", apiKeysForm(['permissions' => [], 'expires_on' => '2026-12-23']))->assertSessionHasNoErrors();

    $this->delete('/admin/api/'.ApiKey::withoutGlobalScopes()->firstWhere('name', 'Pointeuse')->id, ['password' => 'password'])->assertSessionHasNoErrors();
    $this->put("/admin/api/{$old->id}", apiKeysForm(['permissions' => []]))->assertSessionHasNoErrors();
});

// ---------------------------------------------------------------- changes

test('a key is corrected or extended with the password; what it reads never changes', function () {
    $text = $this->apiKey($this->a->company, [ApiPermission::Employees], ['name' => 'Paye', 'expires_on' => '2026-12-31']);
    apiKeysNoticeRead($this->a);
    $key = ApiKey::withoutGlobalScopes()->sole();
    $this->actingAs($this->a->admin);

    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => [], 'password' => 'not-it']))->assertSessionHasErrors(['password']);
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => ['employees', 'leaves']]))
        ->assertSessionHasErrors(['permissions' => 'Ce que lit une clé ne change pas : créez-en une autre.']);
    expect($key->fresh()->name)->toBe('Paye');

    // It expired; correcting it as it is does not bring it back, a later date does.
    $this->travelTo('2027-01-10 09:00:00');
    $this->api($text)->assertStatus(401);
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null, 'expires_on' => '2026-12-31', 'provider' => '']))->assertSessionHasNoErrors()->assertRedirect($this->a->url('/admin/api'));
    $this->api($text)->assertStatus(401);
    foreach (['2027-01-10', '2029-01-11'] as $date) {
        $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null, 'expires_on' => $date]))->assertSessionHasErrors(['expires_on']);
    }
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null, 'cndp_authorised_on' => '2027-01-08']))->assertSessionHasNoErrors();
    $this->api($text)->assertOk()->assertJsonPath('data.name', 'Logiciel de paie')->assertJsonPath('data.permissions', ['employees']);

    // The same again: nothing to note.
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null, 'cndp_authorised_on' => '2027-01-08']))->assertSessionHasNoErrors();
    expect(apiKeysLog($this->a))->toBe([
        'Clé modifiée : Logiciel de paie (avant « Paye »)',
        "Clé modifiée : Logiciel de paie (prestataire, autorisation CNDP, jusqu'au 24/12/2027)",
    ]);
});

test('a revoked key stops at once and for good', function () {
    $text = $this->apiKey($this->a->company);
    apiKeysNoticeRead($this->a);
    $key = ApiKey::withoutGlobalScopes()->sole();
    $this->actingAs($this->a->admin);

    $this->delete("/admin/api/{$key->id}", ['password' => 'not-it'])->assertSessionHasErrors(['password']);
    $this->delete("/admin/api/{$key->id}")->assertSessionHasErrors(['password']);
    $this->api($text)->assertOk();

    $this->delete("/admin/api/{$key->id}", ['password' => 'password'])->assertSessionHasNoErrors()->assertRedirect($this->a->url('/admin/api'));
    $this->api($text)->assertStatus(401);
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null]))->assertStatus(409);
    $this->delete("/admin/api/{$key->id}", ['password' => 'password'])->assertStatus(409);

    // The row stays: it says who received the data, and who stopped it.
    $this->get('/admin/api')->assertInertia(fn (Assert $page) => $page
        ->where('keys.0.state', 'revoked')->where('keys.0.revoked_by', $this->a->admin->name)
        ->where('keys.0.revoked_at', now()->toIso8601String())->where('keys.0.calls', 2)->where('keys.0.failed', 1));
    expect(apiKeysLog($this->a))->toBe(['Clé retirée : Logiciel de paie']);
});

// ---------------------------------------------------------------- the list

test('an unpaid company, whose space is read-only, can still revoke a key', function () {
    $a = $this->a;
    $text = $this->apiKey($a->company);
    $key = ApiKey::findByText($text);
    apiKeysIn($a, fn () => app(PrivacyNotices::class)->current(app(CurrentCompany::class)->get()));
    apiKeysNoticeRead($a);
    Invoice::create([
        'company_id' => $a->company->id, 'kind' => 'month', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'employees' => 3, 'unit_price' => 50,
        'months' => 1, 'amount' => 150, 'company_name' => $a->company->name, 'issued_on' => '2026-11-01', 'due_on' => '2026-11-15',
    ]);

    // Connected programs still read: only a new key, or more time, waits for the payment.
    $this->api($text, '/employees')->assertOk();
    $refused = fn (string $message) => str_contains($message, 'Espace en lecture seule');
    $this->actingAs($a->admin)->post('/admin/api', apiKeysForm())->assertSessionHas('error', $refused);
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null]))->assertSessionHas('error', $refused);
    $this->delete("/admin/api/{$key->id}", ['password' => 'password'])->assertSessionHasNoErrors()->assertSessionMissing('error');
    $this->api($text, '/employees')->assertUnauthorized();
    expect(ApiKey::withoutGlobalScopes()->count())->toBe(1);
});

test('working keys come first, with their last 30 days of calls, in as many queries whatever their number', function () {
    $company = $this->a->company;
    foreach ([['Retirée', '2027-06-01'], ['Expirée', '2026-12-23'], ['Ancienne', '2027-06-01'], ['Bientôt', '2027-01-23'], ['Dernier jour', '2026-12-24']] as [$name, $end]) {
        $this->apiKey($company, attributes: ['name' => $name, 'expires_on' => $end]);
    }
    apiKeysNoticeRead($this->a);
    $keys = ApiKey::withoutGlobalScopes()->get()->keyBy('name');
    $keys['Retirée']->revoke($this->a->admin);
    foreach ([['2026-12-24', 'employees', 5, 1], ['2026-11-25', 'absences', 7, 0], ['2026-11-24', 'employees', 100, 100]] as [$day, $resource, $calls, $failed]) {
        ApiKeyUsage::query()->withoutGlobalScopes()->insert(['company_id' => $company->id, 'api_key_id' => $keys['Ancienne']->id, 'day' => $day, 'resource' => $resource, 'calls' => $calls, 'failed' => $failed]);
    }

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $count = function () use (&$queries) {
        $before = $queries;
        $this->actingAs($this->a->admin)->get('/admin/api')->assertOk();

        return $queries - $before;
    };
    $this->actingAs($this->a->admin)->get('/admin/api')->assertInertia(fn (Assert $page) => $page
        ->where('keys', fn ($rows) => collect($rows)->map(fn ($row) => [$row['name'], $row['state'], $row['days_left'], $row['calls'], $row['failed']])->all() === [
            ['Dernier jour', 'active', 0, 0, 0],
            ['Bientôt', 'active', 30, 0, 0],
            ['Ancienne', 'active', null, 12, 1],
            ['Expirée', 'expired', null, 0, 0],
            ['Retirée', 'revoked', null, 0, 0],
        ])
        ->where('notice', ['again' => false, 'againWithReasons' => false, 'people' => 3]));

    $five = $count();
    foreach (range(1, 5) as $i) {
        $this->apiKey($company, attributes: ['name' => "Autre {$i}"]);
    }
    expect($count())->toBe($five);
});

test('the notice tells everyone the first time a program reads data, then only when it learns why people are away', function () {
    $this->a->employee->forceFill(['deactivated_at' => now()])->save();
    $notice = fn () => $this->actingAs($this->a->admin)->get('/admin/api')->assertOk()->inertiaPage()['props']['notice'];
    $versions = fn () => apiKeysIn($this->a, fn () => PrivacyNotice::query()->orderBy('number')->get(['number', 'must_accept', 'content']));

    expect($notice())->toBe(['again' => true, 'againWithReasons' => true, 'people' => 2]);
    $before = $versions()->count();
    $this->post('/admin/api', apiKeysForm())->assertSessionHasNoErrors();
    expect($versions())->toHaveCount($before + 1)
        ->and($versions()->last()->must_accept)->toBeTrue()
        ->and((string) json_encode($versions()->last()->content, JSON_UNESCAPED_UNICODE))->toContain('Logiciel de paie (Préparer la paie ; prestataire : Cabinet Alami)');

    apiKeysNoticeRead($this->a);
    expect($notice())->toBe(['again' => false, 'againWithReasons' => true, 'people' => 2]);
    $this->post('/admin/api', apiKeysForm(['name' => 'Pointeuse']))->assertSessionHasNoErrors();
    $this->get('/admin/api')->assertOk();
    $this->post('/admin/api', apiKeysForm(['name' => 'Tableau de bord', 'permissions' => ['absences', 'reasons']]))->assertSessionHasNoErrors();
    $this->get('/admin/api')->assertRedirect($this->a->url('/protection-des-donnees'));

    // Revoked: the text no longer names it, nobody is asked again.
    apiKeysNoticeRead($this->a);
    $this->delete('/admin/api/'.ApiKey::withoutGlobalScopes()->firstWhere('name', 'Pointeuse')->id, ['password' => 'password'])->assertSessionHasNoErrors();
    expect($versions()->last()->must_accept)->toBeFalse()
        ->and((string) json_encode($versions()->last()->content, JSON_UNESCAPED_UNICODE))->not->toContain('Pointeuse');
    $this->get('/admin/api')->assertOk();
});

// ---------------------------------------------------------------- who

test('only the Administrateur, and only for their own company', function () {
    $this->apiKey($this->a->company, attributes: ['name' => 'Paie de A', 'provider' => 'Cabinet de A']);
    apiKeysNoticeRead($this->a);
    $key = ApiKey::withoutGlobalScopes()->sole();
    $this->get($this->a->url('/admin/api'))->assertRedirect($this->a->url('/login'));

    foreach ([$this->a->hr, $this->a->employee, User::factory()->forCompany($this->a->company)->create(['role' => 'paie'])] as $user) {
        $this->actingAs($user)->get('/admin/api')->assertForbidden();
        $this->post('/admin/api', apiKeysForm())->assertForbidden();
        $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null]))->assertForbidden();
        $this->delete("/admin/api/{$key->id}", ['password' => 'password'])->assertForbidden();
    }

    $this->actingAs($this->b->admin);
    $this->put("/admin/api/{$key->id}", apiKeysForm(['permissions' => null]))->assertNotFound();
    $this->delete("/admin/api/{$key->id}", ['password' => 'password'])->assertNotFound();
    $this->assertCannotSee($this->get('/admin/api'), 'Paie de A', 'Cabinet de A', $key->prefix);
    // A does see it, unchanged.
    $this->actingAs($this->a->admin)->get('/admin/api')->assertInertia(fn (Assert $page) => $page
        ->has('keys', 1)->where('keys.0.name', 'Paie de A')->where('keys.0.state', 'active')->where('keys.0.start', "rhk_{$key->prefix}_"));
    expect(ApiKey::withoutGlobalScopes()->count())->toBe(1);
});

test('a support visit sees the connected programs, never a key, and changes nothing', function () {
    $this->apiKey($this->a->company);
    apiKeysNoticeRead($this->a);
    $admin = $this->a->admin;
    $this->actingAs($admin)->post('/admin/api', apiKeysForm(['name' => 'Pointeuse']))->assertSessionHasNoErrors();

    $this->a->company->fresh()->forceFill(['support_access_until' => now()->addDay()])->save();
    $this->withSession([SupportSession::KEY => ['platform_admin_id' => 1, 'name' => 'Sara', 'company_id' => $this->a->company->id, 'user_id' => $admin->id, 'expires_at' => now()->addHour()->toIso8601String()]]);
    $page = $this->get('/admin/api')->assertInertia(fn (Assert $page) => $page->has('keys', 2)->where('newKey', null));
    expect((string) json_encode($page->inertiaPage()))->not->toMatch('/rhk_[a-z0-9]+_[A-Za-z0-9]/');

    $key = ApiKey::withoutGlobalScopes()->firstWhere('name', 'Pointeuse');
    $this->post('/admin/api', apiKeysForm(['name' => 'Autre']));
    $this->delete("/admin/api/{$key->id}", ['password' => 'password']);
    expect(ApiKey::withoutGlobalScopes()->count())->toBe(2)
        ->and($key->fresh()->state())->toBe(ApiKey::ACTIVE);
});
