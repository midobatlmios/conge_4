<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\BalanceListRequest;
use App\Models\User;
use App\Services\LeaveCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/** This year's leave balances, as each person sees theirs in the app. */
class BalanceController extends ApiController
{
    public function __invoke(BalanceListRequest $request, LeaveCalculator $calculator): JsonResponse
    {
        $people = User::active()
            ->whereNull('anonymized_at')
            ->when($request->validated('employee'), fn (Builder $q, string $id) => $q->whereKey($id));

        return $this->page($request, $people, function (Collection $page) use ($calculator) {
            $balances = $calculator->balancesOf($page);

            return array_values($page->map(fn (User $user) => $this->present($user, $balances[$user->id]))->all());
        });
    }

    /**
     * @param  array<string, mixed>  $balance  LeaveCalculator::balance()
     * @return array<string, mixed>
     */
    private function present(User $user, array $balance): array
    {
        return [
            'employee' => $this->person($user),
            'year' => today()->year,
            'entitlement' => $balance['annualDays'],
            'earned' => $balance['earnedDays'],
            'used' => $balance['usedDays'],
            'carried_over' => $balance['carriedDays'],
            'carried_over_until' => $balance['carryExpires'],
            'remaining' => $balance['remainingDays'],
            'as_of' => today()->toDateString(),
        ];
    }
}
