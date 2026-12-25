<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\EmployeeListRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class EmployeeController extends ApiController
{
    /** What a record is made of, apart from the account itself. */
    private const WITH = ['department:id,name,updated_at', 'site:id,name,updated_at', 'departures:id,user_id,last_day,updated_at'];

    public function index(EmployeeListRequest $request): JsonResponse
    {
        $status = $request->validated('status', 'active');
        $since = $request->updatedSince();

        $people = User::query()
            ->whereNull('anonymized_at')
            ->when($status === 'active', fn (Builder $q) => $q->whereNull('deactivated_at'))
            ->when($status === 'left', fn (Builder $q) => $q->whereNotNull('deactivated_at'))
            ->when($request->validated('matricule'), fn (Builder $q, string $matricule) => $q->where('matricule', $matricule))
            // Everything updatedAt() looks at.
            ->when($since, fn (Builder $q) => $q->where(function (Builder $q) use ($since) {
                $q->where('users.updated_at', '>=', $since);
                foreach (['department', 'site', 'departures'] as $relation) {
                    $q->orWhereHas($relation, fn (Builder $related) => $related->where('updated_at', '>=', $since));
                }
            }))
            ->with(self::WITH);

        return $this->page($request, $people, fn (Collection $page) => array_values($page->map($this->present(...))->all()));
    }

    public function show(User $employee): JsonResponse
    {
        abort_if($employee->anonymized_at !== null, 404);

        return $this->one($this->present($employee->load(self::WITH)));
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        return [
            ...$this->person($user),
            'email' => $user->email,
            'job_title' => $user->job_title,
            'department' => $user->department?->only(['id', 'name']),
            'site' => $user->site?->only(['id', 'name']),
            'manager_id' => $user->manager_id,
            'hired_on' => $user->hire_date?->toDateString(),
            // The newest one.
            'last_day' => $user->departures->first()?->last_day->toDateString(),
            'active' => $user->isActive(),
            'updated_at' => $this->updatedAt($user),
        ];
    }

    private function updatedAt(User $user): string
    {
        return collect([$user->created_at, $user->updated_at, $user->department?->updated_at, $user->site?->updated_at, ...$user->departures->pluck('updated_at')])
            ->filter()->max()->toIso8601ZuluString();
    }
}
