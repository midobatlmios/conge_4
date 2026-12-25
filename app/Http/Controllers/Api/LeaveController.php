<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\DeletedLeaveListRequest;
use App\Http\Requests\Api\LeaveListRequest;
use App\Models\Demande;
use App\Models\DemandeEvent;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class LeaveController extends ApiController
{
    public function index(LeaveListRequest $request): JsonResponse
    {
        $leaves = Demande::query()
            ->whereHas('user', fn (Builder $user) => $user->whereNull('anonymized_at'))
            ->when($request->validated('employee'), fn (Builder $q, string $id) => $q->where('user_id', $id))
            ->when($request->status(), fn (Builder $q, $status) => $q->where('etat', $status))
            ->when($request->validated('from'), fn (Builder $q, string $day) => $q->whereDate('date_fin', '>=', $day))
            ->when($request->validated('to'), fn (Builder $q, string $day) => $q->whereDate('date_debut', '<=', $day))
            ->when($request->updatedSince(), fn (Builder $q, Carbon $since) => $q->where('demandes.updated_at', '>=', $since))
            ->with('user:id,name,matricule');

        return $this->page($request, $leaves, fn (Collection $page) => array_values($page->map($this->present(...))->all()));
    }

    public function show(Demande $leave): JsonResponse
    {
        abort_if($leave->user === null || $leave->user->anonymized_at !== null, 404);

        return $this->one($this->present($leave));
    }

    /** Deleted requests leave the list without a trace: their numbers, from the history kept of each one. */
    public function deleted(DeletedLeaveListRequest $request): JsonResponse
    {
        $events = DemandeEvent::query()
            ->where('action', 'deleted')
            ->when($request->deletedSince(), fn (Builder $q, Carbon $since) => $q->where('created_at', '>=', $since));

        return $this->page($request, $events, fn (Collection $page) => array_values($page->map(fn (DemandeEvent $event) => [
            'id' => $event->demande_id,
            'deleted_at' => $event->created_at->toIso8601ZuluString(),
        ])->all()));
    }

    /**
     * Never the comments, the CNSS filing nor the certificates.
     *
     * @return array<string, mixed>
     */
    private function present(Demande $leave): array
    {
        $day = fn (string $date) => Carbon::parse($date)->toDateString();

        return [
            'id' => $leave->id,
            'employee' => $this->person($leave->user),
            'status' => $leave->etat->code(),
            'type' => $this->tellsReasons() ? $leave->type_conge->code() : null,
            'starts_on' => $day($leave->date_debut),
            'ends_on' => $day($leave->date_fin),
            'starts_at_noon' => (bool) $leave->start_half,
            'ends_at_noon' => (bool) $leave->end_half,
            'days' => $leave->nbr_jours,
            'requested_on' => $day($leave->date_demande),
            'updated_at' => $leave->updated_at->toIso8601ZuluString(),
        ];
    }
}
