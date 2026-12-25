<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApiPermission;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Requests\Api\ApiListRequest;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\ApiProblem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * What every address of the API answers with (T7): {"data": …}, and for a list
 * {"data": […], "next": the next page's address or null}.
 *
 * Only add fields: removing or renaming one breaks the programs that read it
 * (that would be /v2). Every field is in resources/openapi/v1.json, checked
 * against real answers by ApiDocumentationTest.
 */
abstract class ApiController extends Controller
{
    /** @param  array<string, mixed>  $data */
    protected function one(array $data): JsonResponse
    {
        return ApiProblem::json(['data' => $data]);
    }

    /**
     * One page of $query, in the order of ids: whatever changes meanwhile,
     * nobody is skipped or given twice.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(Collection<int, TModel>): list<array<string, mixed>>  $present
     */
    protected function page(ApiListRequest $request, Builder $query, callable $present): JsonResponse
    {
        $limit = $request->limit();
        $id = $query->getModel()->getQualifiedKeyName();
        $rows = $query->where($id, '>', $request->afterId())->orderBy($id)->limit($limit + 1)->get();
        $page = $rows->take($limit);

        return ApiProblem::json([
            'data' => $present($page),
            'next' => $rows->count() > $limit ? $request->fullUrlWithQuery(['after' => $page->last()?->getKey()]) : null,
        ]);
    }

    /** Whether the key may know why someone is away. */
    protected function tellsReasons(): bool
    {
        $key = request()->attributes->get(AuthenticateApiKey::KEY);

        return $key instanceof ApiKey && $key->allows(ApiPermission::Reasons);
    }

    /**
     * Someone, wherever they are named: enough to find them in the other program.
     *
     * @return array{id: int, matricule: string|null, name: string}
     */
    protected function person(User $user): array
    {
        return ['id' => $user->id, 'matricule' => $user->matricule, 'name' => $user->name];
    }
}
