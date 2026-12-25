<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\AbsenceListRequest;
use App\Models\User;
use App\Services\AbsenceList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class AbsenceController extends ApiController
{
    public function __invoke(AbsenceListRequest $request, AbsenceList $absences): JsonResponse
    {
        [$from, $to] = $request->period();
        $reasons = $this->tellsReasons();

        $people = User::query()
            ->whereNull('anonymized_at')
            // Whoever left before is not away: they are gone.
            ->where(fn (Builder $q) => $q->whereNull('deactivated_at')->orWhere('deactivated_at', '>=', $from))
            ->when($request->validated('employee'), fn (Builder $q, string $id) => $q->whereKey($id))
            ->when($request->validated('department'), fn (Builder $q, string $id) => $q->where('department_id', $id))
            ->with('departures:id,user_id,last_day');

        return $this->page($request, $people, fn (Collection $page) => array_map(fn (array $away) => [
            'date' => $away['date'],
            'employee' => $this->person($away['person']),
            'part' => $away['part'],
            'kind' => $reasons ? ($away['leave'] === null ? 'unjustified' : 'leave') : null,
            'type' => $reasons ? $away['leave']?->type_conge->code() : null,
            'leave_id' => $reasons ? $away['leave']?->id : null,
        ], $absences->days($page, $from, $to, $reasons)));
    }
}
