<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkPeriod;
use App\Models\WorkTeam;
use App\Models\WorkTeamMember;
use App\Notifications\AppNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Tells people when their hours change (roadmap 7.10): the employer has to
 * communicate the working hours, the weekly rest and each change to them
 * (Labour Code, art. 24). Nothing for days already past.
 */
class PlanningNotices
{
    /**
     * What some periods plan changes from a day on.
     *
     * @param  iterable<WorkPeriod>  $periods
     */
    public function periods(iterable $periods, string $from, User $by): void
    {
        $from = max($from, today()->toDateString());
        $concerned = collect($periods)
            ->filter(fn (WorkPeriod $period) => $period->ends_on === null || $period->ends_on->toDateString() >= $from)
            ->groupBy(fn (WorkPeriod $period) => $period->work_team_id ?? 0)
            ->map(fn ($ofTeam) => max($from, $ofTeam->min(fn (WorkPeriod $period) => $period->starts_on->toDateString())));

        foreach ($concerned as $teamId => $day) {
            $members = WorkTeamMember::query()->notOver($day);
            $people = User::active()->whereKeyNot($by->id);
            $people = $teamId === 0
                ? $people->whereNotIn('id', $members->pluck('user_id'))
                : $people->whereIn('id', $members->where('work_team_id', $teamId)->pluck('user_id'));

            Notification::send($people->get(), new AppNotice('Vos horaires de travail changent à partir du :date.', ['date' => self::format($day)], self::link($day)));
        }
    }

    /** @param iterable<User> $people */
    public function joined(iterable $people, WorkTeam $team, string $from, User $by): void
    {
        $this->send($people, $by, 'Vous rejoignez l\'équipe « :team » à partir du :date.', ['team' => $team->name, 'date' => self::format($from)], $from);
    }

    public function left(User $person, WorkTeam $team, string $lastDay, User $by): void
    {
        if ($lastDay >= today()->subDay()->toDateString()) {
            $this->send([$person], $by, 'Vous quittez l\'équipe « :team » : votre dernier jour avec elle est le :date.', ['team' => $team->name, 'date' => self::format($lastDay)], $lastDay);
        }
    }

    /** One day of someone's was changed, or put back as it was. */
    public function day(User $person, string $date, User $by, WorkPlanning $planning): void
    {
        if ($date < today()->toDateString()) {
            return;
        }
        $planned = $planning->dayOf($person, Carbon::parse($date));

        match (true) {
            $planned->shift === null => $this->send([$person], $by, 'Votre journée du :date change : repos.', ['date' => self::format($date)], $date),
            $planned->usual => $this->send([$person], $by, 'Votre journée du :date change : vos heures habituelles, :hours.', [
                'date' => self::format($date), 'hours' => $planned->shift->hours(),
            ], $date),
            default => $this->send([$person], $by, 'Votre journée du :date change : :shift, :hours.', [
                'date' => self::format($date), 'shift' => $planned->shift->name, 'hours' => $planned->shift->hours(),
            ], $date),
        };
    }

    /**
     * @param  iterable<User>  $people
     * @param  array<string, string>  $params
     */
    private function send(iterable $people, User $by, string $key, array $params, string $date): void
    {
        Notification::send(collect($people)->reject(fn (User $person) => $person->is($by) || ! $person->isActive()), new AppNotice($key, $params, self::link($date)));
    }

    private static function format(string $date): string
    {
        return Carbon::parse($date)->format('d/m/Y');
    }

    private static function link(string $date): string
    {
        return '/planning?semaine='.max($date, today()->toDateString());
    }
}
