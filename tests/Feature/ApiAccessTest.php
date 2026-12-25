<?php

use App\Enums\ApiPermission;
use App\Http\Middleware\ResolveCompanyFromHost;
use App\Models\ApiKey;
use App\Models\ApiKeyUsage;
use App\Models\Company;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\AuditChain;
use App\Support\ApiProblem;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CallsApi;

/*
 * The door of the API (T7): the key, whose company it opens, what refuses it,
 * the limits, the errors, and what is counted and logged.
 */

uses(RefreshDatabase::class, CallsApi::class);

beforeEach(fn () => $this->travelTo('2026-12-24 09:00:00'));

/** The error's code, after checking that the answer is a well-formed error with the right status. */
function apiErrorOf(Illuminate\Testing\TestResponse $response): string
{
    $code = $response->json('error.code');
    expect(array_keys(ApiProblem::ALL))->toContain($code);
    [$status, $message] = ApiProblem::ALL[$code];
    $response->assertStatus($status)->assertHeader('Content-Type', 'application/json');
    expect($response->json('error.message'))->toBe($message)
        ->and($response->getContent())->toContain($message); // French letters as they are, not \u00e9

    return $code;
}

test('a key opens its company, says what it reads, and is stored as a hash only', function () {
    $company = Company::findOrFail(Company::FIRST);
    $key = $this->apiKey(permissions: [ApiPermission::Employees, ApiPermission::Reasons], attributes: ['name' => 'Paie']);

    expect($key)->toMatch('/^rhk_[a-z0-9]{10}_[A-Za-z0-9]{40}$/');
    $this->api($key)->assertOk()->assertExactJson(['data' => [
        'company' => $company->name, 'name' => 'Paie', 'permissions' => ['employees', 'reasons'], 'expires_on' => '2027-12-24',
    ]])->assertHeader('Cache-Control', 'no-store, private');

    // Nothing in the database gives the key back.
    [, $prefix, $secret] = explode('_', $key);
    $row = (array) DB::table('api_keys')->first();
    expect($row['prefix'])->toBe($prefix)
        ->and($row['secret_hash'])->toBe(hash('sha256', $secret))
        ->and(implode('|', $row))->not->toContain($secret)
        ->and(ApiKey::first()->toArray())->not->toHaveKey('secret_hash');
});

test('without a working key, the answer says why and gives nothing', function () {
    $key = $this->apiKey();
    [$start, $prefix, $secret] = explode('_', $key);

    expect(apiErrorOf($this->getJson('/api/v1/key')))->toBe('missing_key');
    // In the address, a key ends up in logs and histories: never read there.
    expect(apiErrorOf($this->getJson("/api/v1/key?api_key={$key}&token={$key}")))->toBe('missing_key')
        ->and(apiErrorOf($this->getJson('/api/v1/key', ['Authorization' => 'Basic '.base64_encode($key)])))->toBe('missing_key');

    foreach (['x', "{$start}_{$prefix}_".strrev($secret), "{$start}_{$prefix}", "{$start}_0000000000_{$secret}", "{$key}x", hash('sha256', $secret), "{$start}_{$prefix}_".hash('sha256', $secret)] as $wrong) {
        expect(apiErrorOf($this->api($wrong)))->toBe('invalid_key', $wrong);
    }
    $this->api($key)->assertOk();

    // Its last day included, then no more.
    $this->travelTo('2027-12-24 23:59:00');
    $this->api($key)->assertOk();
    $this->travelTo('2027-12-25 00:01:00');
    expect(apiErrorOf($this->api($key)))->toBe('expired_key');

    ApiKey::first()->revoke(User::factory()->create());
    expect(apiErrorOf($this->api($key)))->toBe('revoked_key');
});

test('a key reads only what it was given', function () {
    $given = $this->apiKey(permissions: [ApiPermission::Leaves]);
    $refused = ['/employees', '/employees/1', '/employees/999999', '/absences', '/balances'];

    foreach ($refused as $path) {
        // The same answer whether the number exists or not.
        expect(apiErrorOf($this->api($given, $path)))->toBe('missing_permission', $path);
    }
    // Reasons alone open nothing.
    $reasons = $this->apiKey(permissions: [ApiPermission::Reasons]);
    foreach ([...$refused, '/leaves', '/leaves/1', '/leaves/deleted'] as $path) {
        expect(apiErrorOf($this->api($reasons, $path)))->toBe('missing_permission', $path);
    }
});

test('every address of the API needs a key, except its description', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/'));
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect($route->methods())->toBe(['GET', 'HEAD'], $route->uri())->and($route->getName())->toStartWith('api.');
        $path = '/'.str_replace(['{employee}', '{leave}'], '1', $route->uri());
        $response = $this->getJson($path);
        $route->getName() === 'api.openapi' ? $response->assertOk() : expect(apiErrorOf($response))->toBe('missing_key', $path);
    }
});

test('it is read-only, and errors are always in its own format', function () {
    $key = $this->apiKey();
    $headers = ['Authorization' => "Bearer {$key}"];

    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        expect(apiErrorOf($this->json($method, '/api/v1/employees', ['name' => 'x'], $headers)))->toBe('read_only', $method);
    }
    // Asked for a page (a browser), still JSON.
    foreach (['/api/v1/inconnu', '/api/v2/key', '/api/v1/employees/abc'] as $path) {
        expect(apiErrorOf($this->get($path, $headers)))->toBe('not_found', $path);
    }

    Route::get('/api/v1/malformee', fn () => abort(400));
    expect(apiErrorOf($this->get('/api/v1/malformee', $headers)))->toBe('invalid_parameters');

    // A fault of ours: no detail, even in debug mode, but it is reported.
    config(['app.debug' => true]);
    Exceptions::fake();
    Route::get('/api/v1/panne', fn () => throw new RuntimeException('mot de passe SQL'));
    $response = $this->get('/api/v1/panne', $headers);
    expect(apiErrorOf($response))->toBe('server_error')->and($response->getContent())->not->toContain('SQL');
    Exceptions::assertReported(RuntimeException::class);
});

test('a suspended company is refused, an unpaid one can still read, a closed one is gone', function () {
    $company = Company::findOrFail(Company::FIRST);
    $key = $this->apiKey();

    $company->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();
    expect(apiErrorOf($this->api($key)))->toBe('company_suspended');

    $company->forceFill(['status' => 'active', 'suspended_at' => null])->save();
    app(CurrentCompany::class)->run($company, fn () => App\Models\Invoice::create([
        'kind' => 'month', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'employees' => 3, 'unit_price' => 50, 'months' => 1,
        'amount' => 150, 'company_name' => 'A', 'issued_on' => '2026-09-01', 'due_on' => '2026-09-16',
    ]));
    expect($company->fresh()->overdueInvoice())->not->toBeNull();
    $this->api($key)->assertOk();

    $company->forceFill(['status' => Company::CLOSED])->save();
    expect(apiErrorOf($this->api($key)))->toBe('invalid_key');
});

test('120 calls a minute for each key, then it is told how long to wait', function () {
    config(['api.calls_per_minute' => 3]);
    [$one, $two] = [$this->apiKey(), $this->apiKey(attributes: ['name' => 'Pointeuse'])];

    foreach ([2, 1, 0] as $left) {
        $this->api($one)->assertOk()->assertHeader('X-RateLimit-Limit', 3)->assertHeader('X-RateLimit-Remaining', $left);
    }
    $response = $this->api($one);
    expect(apiErrorOf($response))->toBe('too_many_calls')
        ->and((int) $response->headers->get('Retry-After'))->toBeBetween(1, 60);
    // Another key has its own count.
    $this->api($two)->assertOk();
    $this->travel(61)->seconds();
    $this->api($one)->assertOk();
});

test('guessing keys is slowed down, without stopping a right one', function () {
    config(['api.wrong_keys_per_minute' => 3]);
    $key = $this->apiKey();

    foreach (range(1, 3) as $i) {
        expect(apiErrorOf($this->api('rhk_0000000000_'.str_repeat((string) $i, 40))))->toBe('invalid_key');
    }
    $response = $this->api('rhk_0000000000_'.str_repeat('4', 40));
    expect(apiErrorOf($response))->toBe('too_many_calls')->and((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);
    $this->api($key)->assertOk();
});

test('every call is counted, and the access log gets one entry a day for each kind of data', function () {
    Route::middleware(['api', App\Http\Middleware\AuthenticateApiKey::class])->get('/api/v1/essai/{ok}', fn (string $ok) => $ok === '1' ? ['data' => []] : abort(404))
        ->name('api.leaves.essai');
    $key = $this->apiKey(attributes: ['name' => 'Paie']);
    $log = fn () => PersonalDataAccess::where('action', 'api_read')->get();

    // Refused: counted, but nothing was read.
    $this->api($key, '/essai/0');
    expect($log())->toHaveCount(0)->and(ApiKey::first()->last_used_at)->toBeNull();

    foreach (range(1, 3) as $i) {
        $this->api($key, '/essai/1')->assertOk();
    }
    $usage = ApiKeyUsage::sole();
    expect($usage->only(['resource', 'calls', 'failed', 'logged']))->toBe(['resource' => 'leaves', 'calls' => 4, 'failed' => 1, 'logged' => true])
        ->and($usage->day->toDateString())->toBe('2026-12-24');
    $entry = $log()->sole();
    expect($entry->only(['actor_id', 'subject_id', 'detail']))->toBe([
        'actor_id' => null, 'subject_id' => null, 'detail' => 'Paie : demandes de congé, avec le motif',
    ])->and($entry->actorName())->toBe('Logiciel connecté');
    expect(ApiKey::first())->last_used_at->toDateTimeString()->toBe('2026-12-24 09:00:00')->last_ip->toBe('127.0.0.1');

    // The next day, a new line and a new entry; checking the key reads nobody's data.
    $this->travelTo('2026-12-25 08:00:00');
    $this->api($key, '/essai/1');
    $this->api($key)->assertOk();
    expect(ApiKeyUsage::count())->toBe(3)->and($log())->toHaveCount(2);
    expect(app(AuditChain::class)->check(Company::FIRST)->intact())->toBeTrue();

    // Refused calls of a key that was withdrawn are counted, but it was not used since.
    ApiKey::first()->revoke(User::factory()->create());
    $this->travelTo('2026-12-26 08:00:00');
    $this->api($key, '/essai/1')->assertUnauthorized();
    expect(ApiKeyUsage::whereDate('day', '2026-12-26')->sole()->only(['calls', 'failed']))->toBe(['calls' => 1, 'failed' => 1])
        ->and(ApiKey::first()->last_used_at->toDateString())->toBe('2026-12-25')
        ->and($log())->toHaveCount(2);
});

test('a call is nobody\'s visit: no session, no cookie, no activity', function () {
    $company = Company::findOrFail(Company::FIRST);
    $key = $this->apiKey();

    $response = $this->actingAs(User::factory()->create())->api($key)->assertOk();
    expect($response->headers->getCookies())->toBe([])->and($company->fresh()->last_active_at)->toBeNull();
    // Another website's page cannot call it.
    $this->getJson('/api/v1/key', ['Authorization' => "Bearer {$key}", 'Origin' => 'https://example.com'])->assertHeaderMissing('Access-Control-Allow-Origin');
    expect(app(CurrentCompany::class)->isSet())->toBeFalse();
});

test('on a company\'s own address, only its keys work', function () {
    $company = Company::findOrFail(Company::FIRST);
    $other = Company::create(['name' => 'Bennani Textile', 'slug' => 'bennani']);
    [$key, $theirs] = [$this->apiKey(), $this->apiKey($other)];
    $host = app(CompanyHost::class);

    $this->api($key, $host->url($company, '/api/v1/key'))->assertOk();
    expect(apiErrorOf($this->api($theirs, $host->url($company, '/api/v1/key'))))->toBe('invalid_key')
        ->and(apiErrorOf($this->api($key, 'http://inconnue.'.CompanyHost::domain().'/api/v1/key')))->toBe('invalid_key');
    // The app's own address takes them all: the key names the company.
    $root = rtrim(config('app.url'), '/');
    $this->api($key, "{$root}/api/v1/key")->assertJsonPath('data.company', $company->name);
    $this->api($theirs, "{$root}/api/v1/key")->assertJsonPath('data.company', $other->name);
})->skip(fn () => CompanyHost::single(), 'subdomains');

test('the documentation page is open to everyone', function () {
    expect(ResolveCompanyFromHost::PLATFORM_ROUTES)->toContain('api.docs');
    $this->get('/documentation-api')->assertOk();
    $this->get(rtrim(config('app.url'), '/').'/documentation-api')->assertOk();
});
