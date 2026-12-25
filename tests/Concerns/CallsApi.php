<?php

namespace Tests\Concerns;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\Company;
use App\Support\CurrentCompany;
use Illuminate\Testing\TestResponse;

/** Calls the API (T7) as a connected program: with a key, nobody signed in. */
trait CallsApi
{
    /**
     * A new key of $company (the first one by default), reading everything
     * unless told otherwise; its text.
     *
     * @param  list<ApiPermission>|null  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function apiKey(?Company $company = null, ?array $permissions = null, array $attributes = []): string
    {
        $company ??= Company::query()->findOrFail(Company::FIRST);

        return app(CurrentCompany::class)->run($company, fn () => (new ApiKey([
            'name' => 'Logiciel de paie',
            'purpose' => 'Préparer la paie',
            'permissions' => array_column($permissions ?? ApiPermission::cases(), 'value'),
            'expires_on' => today()->addYear(),
            ...$attributes,
        ]))->issue());
    }

    /** GET $path ("/employees?limit=2", or the full address in « next »). */
    protected function api(string $key, string $path = '/key'): TestResponse
    {
        return $this->getJson(str_starts_with($path, 'http') ? $path : '/api/v1'.$path, ['Authorization' => "Bearer {$key}"]);
    }
}
