<?php

namespace App\Http\Controllers;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\Company;
use App\Support\ApiProblem;
use App\Support\CompanyHost;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How to connect a program (T7), for whoever writes it. Everything about the
 * addresses comes from resources/openapi/v1.json: the page shows it, tools
 * such as Postman read the file itself.
 */
class ApiDocumentationController extends Controller
{
    public function page(CompanyHost $host): Response
    {
        // The public demo's key (demo:refresh) is no secret: it opens fictitious data.
        $demo = Company::query()->where('status', Company::DEMO)->first();
        $demoKey = $demo === null ? null : ApiKey::demoText();

        return Inertia::render('ApiDocumentation', [
            'spec' => self::document(),
            'specUrl' => route('api.openapi'),
            // With the demo's own address: on another company's, its key is refused.
            'demo' => $demoKey === null ? null : [
                'key' => $demoKey,
                'url' => $host->url($demo, '/api/v1'),
                'callsPerMinute' => (int) config('api.demo_calls_per_minute'),
            ],
            'callsPerMinute' => (int) config('api.calls_per_minute'),
            'permissions' => collect(ApiPermission::cases())->mapWithKeys(fn (ApiPermission $permission) => [$permission->value => $permission->label()]),
            'problems' => collect(ApiProblem::ALL)->map(fn (array $problem, string $code) => ['code' => $code, 'status' => $problem[0], 'message' => $problem[1]])->values(),
        ]);
    }

    /** The OpenAPI file, with this installation's name and address. */
    public function file(): JsonResponse
    {
        return ApiProblem::json(self::document());
    }

    /** @return array<string, mixed> */
    public static function document(): array
    {
        $document = json_decode((string) file_get_contents(resource_path('openapi/v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $document['info']['title'] = config('app.name').' : API';
        $document['servers'] = [['url' => url('/api/v1')]];
        $document['externalDocs'] = ['description' => 'Guide et exemples', 'url' => route('api.docs')];

        return $document;
    }
}
