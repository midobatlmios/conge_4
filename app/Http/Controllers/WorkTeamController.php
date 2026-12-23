<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkPeriod;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Services\PlanningNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Work teams (roadmap 7.10), role:admin,rh: who is in them from when, and the
 * cycle each follows. The page is WorkScheduleController::index().
 */
class WorkTeamController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        WorkTeam::create($this->validateTeam($request));

        return back()->with('success', 'Équipe ajoutée.');
    }

    public function update(Request $request, WorkTeam $team): RedirectResponse
    {
        $team->update($this->validateTeam($request, $team));

        return back()->with('success', 'Équipe enregistrée.');
    }

    /** Only a team nobody has worked in: without it, their past hours would be read as the company's usual ones. */
    public function destroy(WorkTeam $team): RedirectResponse
    {
        if ($team->members()->whereDate('starts_on', '<', today())->exists()) {
            throw ValidationException::withMessages(['team' => __('Cette équipe a déjà travaillé : gardez-la pour l\'historique et retirez-en les employés.')]);
        }
        $team->delete();

        return back()->with('success', 'Équipe supprimée.');
    }

    /** People join from a day on; they leave the team they were in the day before. */
    public function join(Request $request, WorkTeam $team, PlanningNotices $notices): RedirectResponse
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct', User::existsInCompany()->whereNull('deactivated_at')],
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ], ['user_ids.required' => __('Choisissez au moins un employé.')], ['user_ids.*' => 'employé', 'starts_on' => 'date d\'arrivée']);

        $people = User::findMany($validated['user_ids']);
        DB::transaction(fn () => $people->each(fn (User $person) => $team->join($person, $validated['starts_on'])));
        $notices->joined($people, $team, $validated['starts_on'], $request->user());

        return back()->with('success', count($people) > 1 ? 'Employés ajoutés à l\'équipe.' : 'Employé ajouté à l\'équipe.');
    }

    /** Someone leaves after a last day; before their first one, they were never in the team. */
    public function leave(Request $request, WorkTeamMember $member, PlanningNotices $notices): RedirectResponse
    {
        $validated = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']], [], ['last_day' => 'dernier jour']);
        if ($validated['last_day'] < $member->starts_on->toDateString()) {
            $member->delete();
        } else {
            $member->update(['ends_on' => $validated['last_day']]);
        }
        $notices->left($member->user, $member->team, $validated['last_day'], $request->user());

        return back()->with('success', 'Employé retiré de l\'équipe.');
    }

    /** A team, or everyone without one, follows a cycle from a day on. */
    public function assign(Request $request, PlanningNotices $notices): RedirectResponse
    {
        $validated = $request->validate([
            'work_team_id' => ['nullable', 'integer', WorkTeam::existsInCompany()],
            'work_cycle_id' => ['required', 'integer', WorkCycle::existsInCompany()],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            // The week (whole weeks) or the day (continuous) of the cycle to begin with, from 0.
            'first' => ['required', 'integer', 'min:0'],
        ], [], ['work_cycle_id' => 'cycle', 'starts_on' => 'premier jour', 'ends_on' => 'dernier jour', 'first' => 'départ']);

        $cycle = WorkCycle::findOrFail($validated['work_cycle_id']);
        $team = isset($validated['work_team_id']) ? WorkTeam::findOrFail($validated['work_team_id']) : null;
        $first = (int) $validated['first'];
        if ($cycle->weekly) {
            // The first day may be any day of that week.
            $first = $first * 7 + Carbon::parse($validated['starts_on'])->isoWeekday() - 1;
        }
        if ($first >= count($cycle->days)) {
            throw ValidationException::withMessages(['first' => __('Ce cycle est plus court.')]);
        }

        $period = DB::transaction(function () use ($cycle, $team, $validated, $first) {
            $end = $validated['ends_on'] ?? null;
            // Those it would hide from their first day to their last: it takes their place.
            WorkPeriod::query()->where('work_team_id', $team?->id)->whereDate('starts_on', $validated['starts_on'])
                ->when($end !== null, fn ($query) => $query->whereNotNull('ends_on')->whereDate('ends_on', '<=', $end))
                ->get()->each->delete();

            return $cycle->assign($team, $validated['starts_on'], $end, $first);
        });
        $notices->periods([$period], $validated['starts_on'], $request->user());

        return back()->with('success', __('Cycle donné à partir du :date.', ['date' => $period->starts_on->format('d/m/Y')]));
    }

    /** The cycle stops after a last day; before its first one, it never applied. */
    public function stop(Request $request, WorkPeriod $period, PlanningNotices $notices): RedirectResponse
    {
        $validated = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']], [], ['last_day' => 'dernier jour']);
        if ($validated['last_day'] < $period->starts_on->toDateString()) {
            $notices->periods([$period], $period->starts_on->toDateString(), $request->user());
            $period->delete();
        } else {
            $notices->periods([$period], Carbon::parse($validated['last_day'])->addDay()->toDateString(), $request->user());
            $period->update(['ends_on' => $validated['last_day']]);
        }

        return back()->with('success', 'Cycle arrêté.');
    }

    /** @return array<string, mixed> */
    private function validateTeam(Request $request, ?WorkTeam $team = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:60', WorkTeam::uniqueInCompany('name')->ignore($team)]], [], ['name' => 'nom']);
    }
}
