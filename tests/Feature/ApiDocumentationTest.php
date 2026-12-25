<?php

use App\Enums\ApiPermission;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Requests\Api\ApiListRequest;
use App\Models\ApiKey;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\DemandeEvent;
use App\Models\Department;
use App\Models\Departure;
use App\Models\Site;
use App\Models\User;
use App\Services\PrivacyNotices;
use App\Support\ApiProblem;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CallsApi;
use Tests\Support\OpenApiChecker;

/*
 * The documentation of the API (T7) tells the truth: resources/openapi/v1.json
 * is compared with the routes, the parameters and real answers. The page made
 * from it is open to everyone, and gives the public demo's key.
 */

uses(RefreshDatabase::class, CallsApi::class);

beforeEach(fn () => $this->travelTo('2026-12-24 09:00:00')); // a Thursday

/** Where this answer to $path, as the file writes it, is not what the file says. */
function apiDocsProblems(TestResponse $response, string $path): array
{
    $checker = new OpenApiChecker;
    $described = $checker->answers($path)[$response->getStatusCode()] ?? null;

    return $described === null
        ? ["{$path}: {$response->getStatusCode()} is not described"]
        : $checker->problems(OpenApiChecker::decode($response->getContent()), $described->schema, $path);
}

/** Company #1 with every case the API can meet in December 2026: each status, kind of leave and empty field. */
function apiDocsCompany(): void
{
    CompanySetting::create(['name' => 'X', 'address' => 'x', 'city' => 'x', 'signatory_name' => 'X', 'attendance_started_on' => '2026-12-14']);
    $complete = [
        'department_id' => Department::create(['name' => 'Finance'])->id,
        'site_id' => Site::create(['name' => 'Casablanca'])->id,
        'job_title' => 'Comptable',
        'matricule' => 'EX-012',
    ];
    $manager = User::factory()->create(['hire_date' => null]);
    $salma = User::factory()->create([...$complete, 'manager_id' => $manager->id, 'hire_date' => '2021-03-01']);
    $leaving = User::factory()->create(['hire_date' => '2026-06-01']);
    $gone = User::factory()->create(['deactivated_at' => '2026-11-30 18:00:00']);
    foreach ([[$leaving, '2027-01-15'], [$gone, '2026-11-30']] as [$person, $lastDay]) {
        Departure::create(['user_id' => $person->id, 'reason' => 'demission', 'notified_on' => '2026-10-01', 'last_day' => $lastDay]);
    }

    $leave = fn (User $user, string $from, string $to, LeaveType $type, LeaveStatus $status = LeaveStatus::Accepted, array $half = []) => createDemandeForTest($user, [
        'date_demande' => '2026-11-02', 'date_debut' => $from, 'date_fin' => $to, 'type_conge' => $type->value, 'etat' => $status->value, ...$half,
    ]);
    // One day of each kind, from Tuesday the 1st, then one request in each other status.
    foreach (LeaveType::cases() as $i => $type) {
        $day = ['01', '02', '03', '04', '07', '08', '09'][$i];
        $leave($salma, "2026-12-{$day}", "2026-12-{$day}", $type);
    }
    foreach (LeaveStatus::cases() as $i => $status) {
        $leave($leaving, '2027-01-0'.($i + 4), '2027-01-0'.($i + 4), LeaveType::Annual, $status);
    }
    // From Monday noon to Wednesday noon; nobody clocks in but the manager, so the mornings around it are missed.
    $leave($salma, '2026-12-14', '2026-12-16', LeaveType::Annual, half: ['start_half' => true, 'end_half' => true]);
    foreach (range(14, 23) as $day) {
        AttendanceRecord::create(['user_id' => $manager->id, 'date' => "2026-12-{$day}", 'clock_in' => '08:30', 'clock_out' => '18:00']);
    }

    foreach (['2027-02-01', '2027-02-02'] as $day) {
        $deleted = $leave($salma, $day, $day, LeaveType::Annual);
        DemandeEvent::recordDeleted($deleted);
        $deleted->delete();
    }
}

test('every address of the API is in the file, and nothing else', function () {
    $checker = new OpenApiChecker;
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/') && $route->getName() !== 'api.openapi')
        ->keyBy(fn ($route) => substr($route->uri(), strlen('api/v1')));

    expect(array_keys((array) $checker->spec->paths))->toEqualCanonicalizing($routes->keys()->all());
    foreach ($checker->spec->paths as $path => $methods) {
        $access = collect($routes[$path]->gatherMiddleware())->first(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'api.permission:'));

        expect(array_keys((array) $methods))->toBe(['get'], $path)
            ->and(array_keys($checker->parameters($path, 'path')))->toBe($routes[$path]->parameterNames(), $path)
            ->and($methods->get->{'x-permission'} ?? null)->toBe($access === null ? null : substr($access, strlen('api.permission:')), $path);
    }
});

test('its codes are the app\'s, and its examples follow its own rules', function () {
    $checker = new OpenApiChecker;
    ['schemas' => $schemas, 'responses' => $responses] = (array) $checker->spec->components;

    expect($schemas->Key->properties->permissions->items->enum)->toBe(ApiPermission::values())
        ->and($schemas->LeaveStatus->enum)->toBe(array_map(fn (LeaveStatus $status) => $status->code(), LeaveStatus::cases()))
        ->and($schemas->LeaveType->enum)->toBe([...array_map(fn (LeaveType $type) => $type->code(), LeaveType::cases()), null])
        ->and($schemas->Error->properties->error->properties->code->enum)->toBe(array_keys(ApiProblem::ALL));

    // The page says that every field is always there: only an error's « fields » is not.
    foreach ($schemas as $name => $schema) {
        expect($schema->required ?? [])->toBe(array_keys((array) ($schema->properties ?? [])), $name);
    }

    // Each error names its codes, with the app's own message in the example.
    foreach ($responses as $name => $response) {
        ['code' => $code, 'message' => $message] = (array) $response->content->{'application/json'}->example->error;
        [$status, $words] = ApiProblem::ALL[$code];
        expect($message)->toBe($words, $name);
        foreach (array_keys(array_filter(ApiProblem::ALL, fn (array $problem) => $problem[0] === $status)) as $sibling) {
            expect($response->description)->toContain("`{$sibling}`");
        }
    }

    foreach ($checker->spec->paths as $path => $methods) {
        foreach ($checker->answers($path) as $status => $answer) {
            expect($checker->problems($answer->example, $answer->schema, "{$path} {$status}"))->toBe([]);
        }
        foreach ([...$checker->parameters($path, 'path'), ...$checker->parameters($path, 'query')] as $name => $parameter) {
            $schema = $checker->resolve($parameter->schema);
            foreach (array_filter([$schema->example ?? null, $schema->default ?? null]) as $value) {
                expect($checker->problems($value, $schema, "{$path} {$name}"))->toBe([]);
            }
        }
    }
});

test('a list takes the parameters of the file, within the same limits, and no others', function () {
    config(['api.calls_per_minute' => 1000]);
    apiDocsCompany();
    $checker = new OpenApiChecker;
    $key = $this->apiKey();
    $status = fn (string $path, string $query) => $this->api($key, "{$path}?{$query}")->getStatusCode();

    foreach ($checker->spec->paths as $path => $methods) {
        $parameters = $checker->parameters($path, 'query');
        if ($parameters === []) {
            continue;
        }

        // What the endpoint reads: the rules of its request.
        $action = Route::getRoutes()->match(request()->create("/api/v1{$path}"))->getAction('uses');
        [$controller, $method] = [...explode('@', $action), '__invoke'];
        $request = collect((new ReflectionMethod($controller, $method))->getParameters())
            ->map(fn (ReflectionParameter $parameter) => (string) $parameter->getType())->first(fn (string $type) => is_subclass_of($type, ApiListRequest::class));
        expect(array_keys((new $request)->rules()))->toEqualCanonicalizing(array_keys($parameters), $path);
        expect((array) $parameters['limit']->schema)->toMatchArray(['minimum' => 1, 'maximum' => ApiListRequest::MAX, 'default' => ApiListRequest::MAX]);

        expect($status($path, 'limite=5'))->toBe(422, $path);
        foreach ($parameters as $name => $parameter) {
            $schema = $checker->resolve($parameter->schema);
            [$right, $wrong] = match (true) {
                isset($schema->enum) => [$schema->enum, [strtoupper($schema->enum[0]), 'autre']],
                isset($schema->maximum) => [[$schema->minimum, $schema->maximum], [$schema->minimum - 1, $schema->maximum + 1, '1.5']],
                isset($schema->minimum) => [[$schema->minimum], [$schema->minimum - 1, 'x']],
                $schema->type === 'integer' => [[['employee' => User::first(), 'department' => Department::first()][$name]->id], ['999999', 'x']],
                isset($schema->maxLength) => [[str_repeat('x', $schema->maxLength)], [str_repeat('x', $schema->maxLength + 1)]],
                ($schema->format ?? null) === 'date' => [[$schema->example], ['2026-02-30', '24/12/2026', '2026-12-24T08:00:00Z']],
                // A moment, as the descriptions say.
                default => [['2026-12-24', $schema->example, '2026-12-24T08:00:00%2B01:00'], ['2026-02-30', '24/12/2026', 'hier']],
            };
            foreach ($right as $value) {
                expect($status($path, "{$name}={$value}"))->toBe(200, "{$path}?{$name}={$value}");
            }
            foreach (['', ...$wrong] as $value) {
                expect($status($path, "{$name}={$value}"))->toBe(422, "{$path}?{$name}={$value}");
            }
            if (isset($schema->default)) {
                expect($this->api($key, "{$path}?{$name}={$schema->default}")->json('data'))->toBe($this->api($key, $path)->json('data'), "{$path} {$name}");
            }
        }

        // The example shown on the page.
        expect($status($path, $methods->get->{'x-example-query'} ?? ''))->toBe(200, $path);
    }
});

test('real answers are what the file says, nothing more and nothing less', function () {
    config(['api.calls_per_minute' => 1000]);
    apiDocsCompany();
    $checker = new OpenApiChecker;
    $queries = [
        '/key' => '',
        '/employees' => '?status=all&limit=2',
        '/leaves' => '?limit=5',
        '/leaves/deleted' => '?limit=1',
        '/absences' => '?from=2026-12-01&to=2026-12-31&limit=2',
        '/balances' => '?limit=2',
    ];
    $answers = [];
    $read = function (string $key, string $path, string $url) use (&$answers): stdClass {
        $response = $this->api($key, $url)->assertOk();
        expect(apiDocsProblems($response, $path))->toBe([]);

        return $answers[$path][] = OpenApiChecker::decode($response->getContent());
    };

    $withoutReasons = array_values(array_filter(ApiPermission::cases(), fn (ApiPermission $permission) => $permission !== ApiPermission::Reasons));
    foreach ([$this->apiKey(), $this->apiKey(permissions: $withoutReasons)] as $key) {
        foreach ($queries as $path => $query) {
            $next = $path.$query;
            while ($next !== null) {
                $page = $read($key, $path, $next);
                $next = $page->next ?? null;
                if (in_array($path, ['/employees', '/leaves'], true)) {
                    foreach ($page->data as $item) {
                        $one = $read($key, $path === '/leaves' ? '/leaves/{leave}' : '/employees/{employee}', "{$path}/{$item->id}");
                        expect($one->data)->toEqual($item);
                    }
                }
            }
        }
    }

    // Every address, code and empty field was met, so nothing above passed for lack of data.
    foreach (array_keys((array) $checker->spec->paths) as $path) {
        expect($checker->unseen($answers[$path] ?? [], $checker->answers($path)[200]->schema, $path))->toBe([]);
    }
});

test('each address gives the errors announced, in the form announced', function () {
    config(['api.calls_per_minute' => 1000]);
    $checker = new OpenApiChecker;
    $suspended = Company::create(['name' => 'Bennani Textile', 'slug' => 'bennani', 'status' => 'suspended']);
    [$key, $busy, $refused] = [$this->apiKey(), $this->apiKey(), $this->apiKey($suspended)];
    $root = rtrim(config('app.url'), '/').'/api/v1';

    foreach (array_keys((array) $checker->spec->paths) as $path) {
        $url = $root.preg_replace('/\{\w+\}/', '999999', $path);
        $errors = [401 => $this->getJson($url), 403 => $this->api($refused, $url)];
        if ($checker->parameters($path, 'path') !== []) {
            $errors[404] = $this->api($key, $url);
        }
        if ($checker->parameters($path, 'query') !== []) {
            $errors[422] = $this->api($key, "{$url}?limite=5");
        }
        config(['api.calls_per_minute' => 1]);
        $this->api($busy, "{$root}/key");
        $errors[429] = $this->api($busy, $url)->assertHeader('Retry-After');
        config(['api.calls_per_minute' => 1000]);

        expect(array_diff(array_keys($checker->answers($path)), [200]))->toEqualCanonicalizing(array_keys($errors), $path);
        foreach ($errors as $status => $response) {
            expect($response->getStatusCode())->toBe($status, $path)->and(apiDocsProblems($response, $path))->toBe([]);
        }
    }

    // Those that no address announces: a fault of ours, a POST…
    foreach (array_keys(ApiProblem::ALL) as $code) {
        $answer = OpenApiChecker::decode((string) ApiProblem::answer(new ApiProblem($code))->getContent());
        expect($checker->problems($answer, $checker->spec->components->schemas->Error, $code))->toBe([])->and($answer->error->code)->toBe($code);
    }
});

test('the comparison notices what is wrong', function () {
    $checker = new OpenApiChecker;
    ['Employee' => $employee, 'Leave' => $leave, 'Key' => $key] = (array) $checker->spec->components->schemas;
    $example = fn (string $path) => $checker->answers($path)[200]->example->data;
    $with = fn (stdClass $data, array $changes) => (object) [...(array) $data, ...$changes];
    $without = fn (stdClass $data, string $name) => (object) array_diff_key((array) $data, [$name => null]);

    [$salma, $request] = [$example('/employees/{employee}'), $example('/leaves/{leave}')];
    expect($checker->problems($salma, $employee, 'x'))->toBe([])->and($checker->problems($request, $leave, 'x'))->toBe([]);

    foreach ([
        [$with($salma, ['cin' => 'AB123']), $employee], // a field nobody wrote down
        [$without($salma, 'site'), $employee],
        [$with($salma, ['id' => '12']), $employee],
        [$with($salma, ['name' => null]), $employee],
        [$with($salma, ['hired_on' => '01/03/2021']), $employee],
        [$with($salma, ['updated_at' => '2026-12-02T09:14:00+01:00']), $employee],
        [$with($salma, ['email' => 'salma']), $employee],
        [$with($salma, ['department' => (object) ['id' => 3, 'name' => 'Finance', 'head' => 4]]), $employee],
        [$with($request, ['status' => 'acceptée']), $leave],
        [$with($request, ['days' => 3.25]), $leave],
        [$with($request, ['days' => -1]), $leave],
        [$with($request, ['starts_at_noon' => 0]), $leave],
        [$with($example('/key'), ['permissions' => ['employees', 'salaries']]), $key],
        [$with($example('/key'), ['permissions' => (object) []]), $key],
        [[], $key],
    ] as $i => [$value, $schema]) {
        expect($checker->problems($value, $schema, 'x'))->toHaveCount(1, "case {$i}");
    }
});

test('the page and the file are open to everyone, with the address they were opened at', function () {
    $checker = new OpenApiChecker;
    $company = Company::findOrFail(Company::FIRST);
    $key = $this->apiKey();

    $space = app(CompanyHost::class)->url($company);
    $person = User::factory()->create(['locale' => 'ar']);
    // As in the app: the public site has no company.
    app(CurrentCompany::class)->fallBackTo(null);

    // A visitor on the public site or in a company's space, then someone signed in there.
    foreach ([[config('app.url'), null], [$space, null], [$space, $person]] as [$address, $signedIn]) {
        if ($signedIn !== null) {
            $this->actingAs($signedIn);
        }
        $api = rtrim($address, '/').'/api/v1';
        $this->get(rtrim($address, '/').'/documentation-api')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('ApiDocumentation')
            ->where('spec.servers', [['url' => $api]])
            ->where('specUrl', "{$api}/openapi.json")
            ->where('callsPerMinute', 120)
            ->where('demo', null)
            ->where('permissions.reasons', 'Motif des absences')
            ->where('problems.0', ['code' => 'missing_key', 'status' => 401, 'message' => ApiProblem::ALL['missing_key'][1]])
            ->has('problems', count(ApiProblem::ALL)));
        $this->api($key, "{$api}/key")->assertOk();

        // The file itself, with this installation's name and address in it.
        $served = OpenApiChecker::decode($this->getJson("{$api}/openapi.json")->assertOk()->getContent());
        expect($served->info->title)->toBe(config('app.name').' : API')->and($served->servers)->toEqual([(object) ['url' => $api]]);
        [$served->info->title, $served->servers] = [$checker->spec->info->title, $checker->spec->servers];
        unset($served->externalDocs);
        expect($served)->toEqual($checker->spec);
    }

    // The name is a setting: never written.
    expect(file_get_contents(resource_path('openapi/v1.json')))->not->toContain(config('app.name'));
    $this->get(rtrim(config('app.url'), '/').'/sitemap.xml')->assertOk()->assertSee('/documentation-api</loc>', false);
});

test('the public demo has a key to try with, the same every night, and the page gives it', function () {
    Storage::fake('uploads');
    $page = rtrim(config('app.url'), '/').'/documentation-api';
    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('demo', null));

    $this->artisan('demo:refresh')->assertSuccessful();
    $key = ApiKey::demoText();
    $demo = Company::where('slug', CompanyHost::DEMO)->sole();
    $api = app(CompanyHost::class)->url($demo, '/api/v1');

    // Also on another company's address, where this key does not work: the demo's own is given.
    foreach ([$page, app(CompanyHost::class)->url(Company::findOrFail(Company::FIRST), '/documentation-api')] as $url) {
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('demo', ['key' => $key, 'url' => $api, 'callsPerMinute' => 30]));
    }
    $this->api($key, "{$api}/key")->assertOk()->assertJsonPath('data.company', $demo->name)->assertJsonPath('data.permissions', ApiPermission::values());
    foreach (['/employees', '/leaves', '/absences', '/balances'] as $path) {
        $response = $this->api($key, "{$api}{$path}")->assertOk();
        expect(apiDocsProblems($response, $path))->toBe([])->and($response->json('data'))->not->toBeEmpty($path);
    }

    // A key changes the data protection notice: visitors are still not asked to accept it.
    app(CurrentCompany::class)->run($demo, function () use ($demo) {
        $number = app(PrivacyNotices::class)->current($demo)->number;
        expect(User::query()->where('privacy_notice_number', $number)->count())->toBe(User::query()->count())
            ->and(User::query()->noticeNotAccepted()->count())->toBe(0);
    });

    $this->travel(1)->days();
    $this->artisan('demo:refresh')->assertSuccessful();
    expect(ApiKey::demoText())->toBe($key)->and(ApiKey::withoutGlobalScopes()->count())->toBe(1);
    // Even if some nights are missed.
    $this->travel(60)->days();
    $this->api($key, "{$api}/key")->assertOk();
});

test('each visitor who tries the demo has their own calls', function () {
    config(['api.demo_calls_per_minute' => 2]);
    $demo = Company::create(['name' => 'Démo', 'slug' => CompanyHost::DEMO, 'status' => Company::DEMO]);
    $key = app(CurrentCompany::class)->run($demo, fn () => (new ApiKey(['name' => 'Essai', 'purpose' => 'x', 'permissions' => [], 'expires_on' => today()]))->issueForDemo());
    $url = app(CompanyHost::class)->url($demo, '/api/v1/key');

    $this->api($key, $url)->assertOk();
    $this->api($key, $url)->assertOk();
    $this->api($key, $url)->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->api($key, $url)->assertOk();
});
