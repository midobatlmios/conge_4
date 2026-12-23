<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\VisitKind;
use App\Models\MedicalVisit;
use App\Models\User;
use App\Models\WorkAccident;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Which medical visits are due (roadmap 7.7, art. 327), read from the hire
 * date, the visits done, sick leave and accidents:
 * - back from more than 3 weeks of sickness, or from an accident: return visit;
 * - never seen and hired within a year: hiring visit, before the trial period ends;
 * - otherwise 12 months after the last visit (6 under 18), or the doctor's date.
 * Someone hired longer ago with no visit on record is listed apart (unknown()).
 */
class OccupationalHealth
{
    /**
     * Visits due within $days days or late, the earliest first.
     *
     * @return list<array<string, mixed>>
     */
    public function due(?int $days = null): array
    {
        $until = today()->addDays($days ?? config('occupational-health.visits.alert_days'));

        return $this->employees()
            ->map(fn (User $user) => $this->nextFor($user))
            ->filter(fn (?array $next) => $next !== null && $next['due_on'] <= $until->toDateString())
            ->sortBy('due_on')->values()->all();
    }

    /** @return list<array{user_id: int, name: string}> No visit on record and hired long ago: HR enters the last one. */
    public function unknown(): array
    {
        return $this->employees()
            ->filter(fn (User $user) => $this->nextFor($user) === null)
            ->map(fn (User $user) => ['user_id' => $user->id, 'name' => $user->name])
            ->values()->all();
    }

    /** @return array<string, mixed>|null The employee's next visit, or null when nothing tells when. */
    public function nextFor(User $user): ?array
    {
        $done = $user->medicalVisits->whereNotNull('done_on')->sortByDesc('done_on');
        $last = $done->first();
        [$kind, $due] = $this->returnVisit($user, $last)
            ?? ($last ? [VisitKind::Periodic, $last->next_due_on ?? $this->nextAfter($user, $last->done_on)] : $this->hiringVisit($user))
            ?? [null, null];

        if ($due === null) {
            return null;
        }

        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'kind' => $kind->value,
            'kind_label' => $kind->label(),
            'due_on' => $due->toDateString(),
            'overdue' => $due->lt(today()),
            // An appointment is already booked.
            'planned_on' => $user->medicalVisits->whereNull('done_on')->min('planned_on')?->toDateString(),
        ];
    }

    /** When the periodic visit after this one is due. */
    public function nextAfter(User $user, Carbon $doneOn): Carbon
    {
        $birth = $user->profile?->birth_date;
        $minor = $birth !== null && $birth->copy()->addYears(18)->gt($doneOn);

        return $doneOn->copy()->addMonthsNoOverflow(config('occupational-health.visits.'.($minor ? 'period_months_minor' : 'period_months')));
    }

    /** @return array{0: VisitKind, 1: Carbon}|null */
    private function hiringVisit(User $user): ?array
    {
        if (! $user->hire_date || $user->hire_date->lt(today()->subMonths(config('occupational-health.visits.hiring_months')))) {
            return null;
        }

        return [VisitKind::Hiring, Carbon::parse($user->currentContract()?->trial_end ?? $user->hire_date)];
    }

    /** @return array{0: VisitKind, 1: Carbon}|null Due the day after a long sick leave or an accident's stop, unless done since. */
    private function returnVisit(User $user, ?MedicalVisit $last): ?array
    {
        $ends = $this->longSickLeaves($user)
            ->concat($user->workAccidents->whereNotNull('stop_to')->map(fn (WorkAccident $accident) => $accident->stop_to))
            // Older ones are covered by the periodic visit.
            ->filter(fn (Carbon $end) => $end->gte(today()->subMonths(3)) && ($last === null || $last->done_on->lte($end)));
        $end = $ends->sort()->last();

        return $end ? [VisitKind::Return, $end->copy()->addDay()] : null;
    }

    /** @return Collection<int, Carbon> Last day of each sickness of more than 3 weeks, extensions joined. */
    private function longSickLeaves(User $user): Collection
    {
        $stops = [];
        foreach ($user->demandes->sortBy('date_debut') as $leave) {
            $from = Carbon::parse($leave->date_debut)->startOfDay();
            $to = Carbon::parse($leave->date_fin)->startOfDay();
            $current = array_key_last($stops);
            // An extension starts the next day, or after the weekend.
            if ($current !== null && $from->lte($stops[$current]['to']->copy()->addDays(3))) {
                $stops[$current]['to'] = $stops[$current]['to']->max($to);
            } else {
                $stops[] = ['from' => $from, 'to' => $to];
            }
        }

        return collect($stops)
            ->filter(fn (array $stop) => (int) $stop['from']->diffInDays($stop['to']) + 1 > config('occupational-health.visits.return_after_days'))
            ->map(fn (array $stop) => $stop['to']);
    }

    /** The next visit of one employee (their file). */
    public function forEmployee(User $user): ?array
    {
        // Read again: the page's own user keeps its relations as they are.
        return $this->nextFor(User::with($this->relations())->findOrFail($user->id));
    }

    /** @return Collection<int, User> */
    private function employees(): Collection
    {
        return User::active()->with($this->relations())->orderBy('name')->get();
    }

    /** @return array<int|string, mixed> Everything nextFor() reads. */
    private function relations(): array
    {
        return [
            'contracts', 'profile:id,user_id,birth_date', 'medicalVisits', 'workAccidents',
            'demandes' => fn ($query) => $query
                ->where('type_conge', LeaveType::Sick)
                ->whereNotIn('etat', LeaveStatus::inactive())
                ->whereDate('date_fin', '>=', today()->subMonths(4)),
        ];
    }
}
