<?php

namespace Database\Seeders;

use App\Models\Demande;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkCycle;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Services\WorkPlanning;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo planning (7.10): since last month the warehouse of Atlas Distribution
 * works in two shifts, a week in the morning then a week in the afternoon.
 * Its manager and the driver keep the company's hours. In the coming days,
 * someone works an extra Saturday and someone else has a day off instead of a
 * working day.
 *
 * Before DemoAttendanceSeeder, which clocks everyone on their own hours. Does
 * nothing when a team already exists.
 */
class DemoPlanningSeeder extends Seeder
{
    /** @var array<string, list<string>> Who is in each team, by login. */
    private const TEAMS = [
        'Équipe A' => ['mustapha.taleb', 'abdelali.ziani'],
        'Équipe B' => ['rachid.boukhris', 'brahim.ouhssain'],
    ];

    public function run(WorkPlanning $planning): void
    {
        app(CurrentCompany::class)->set(DemoSeeder::$companyId);
        if (WorkTeam::exists()) {
            return;
        }

        $morning = $this->shift('Matin', 'amber', '06:00', '14:00');
        $afternoon = $this->shift('Après-midi', 'sky', '14:00', '22:00');
        $saturday = $this->shift('Samedi matin', 'emerald', '08:00', '12:00');

        // 44 h, then 40 h with the whole weekend off.
        $cycle = WorkCycle::create(['name' => '2×8 entrepôt', 'weekly' => true, 'days' => [
            ...array_fill(0, 5, $morning->id), $saturday->id, null,
            ...array_fill(0, 5, $afternoon->id), null, null,
        ]]);

        $since = today()->subMonthNoOverflow()->startOfMonth();
        $since = ($since->isMonday() ? $since : $since->next(Carbon::MONDAY))->toDateString();
        $members = [];
        foreach (self::TEAMS as $name => $logins) {
            $team = WorkTeam::create(['name' => $name]);
            $cycle->assign($team, $since, firstDay: count($members) * 7);
            $members[$name] = User::whereIn('email', array_map(fn (string $login) => $login.'@'.DemoSeeder::$domain, $logins))->orderBy('id')->get();
            $members[$name]->each(fn (User $person) => $team->join($person, $since));
        }

        $this->changes($planning, collect($members)->flatten(1)->all(), $saturday);
    }

    private function shift(string $name, string $color, string $from, string $to): WorkShift
    {
        return WorkShift::create(['name' => $name, 'color' => $color, 'starts_at' => $from, 'ends_at' => $to]);
    }

    /**
     * An extra Saturday for the first person who is off, and a day off for
     * someone else at work, both in the next two weeks.
     *
     * @param  list<User>  $people
     */
    private function changes(WorkPlanning $planning, array $people, WorkShift $saturday): void
    {
        $by = User::where('email', 'rh@'.DemoSeeder::$domain)->value('id');
        $free = fn (User $person, Carbon $day) => ! Demande::where('user_id', $person->id)->awayBetween($day->toDateString(), $day->toDateString())->exists();
        $extra = null;

        for ($day = today()->addDay(); $day->lte(today()->addDays(14)) && ! $extra; $day->addDay()) {
            $extra = $day->isSaturday() ? collect($people)->first(fn (User $person) => $planning->dayOf($person, $day)->shift === null && $free($person, $day)) : null;
            $extra && ShiftChange::create(['user_id' => $extra->id, 'date' => $day->toDateString(), 'work_shift_id' => $saturday->id, 'shift' => $saturday->snapshot(), 'extra' => true, 'reason' => 'Inventaire de l’entrepôt', 'created_by' => $by]);
        }

        for ($day = today()->addDay(); $day->lte(today()->addDays(14)); $day->addDay()) {
            $off = collect($people)->first(fn (User $person) => ! $person->is($extra) && $planning->dayOf($person, $day)->isWorkingDay() && $free($person, $day));
            if ($off) {
                ShiftChange::create(['user_id' => $off->id, 'date' => $day->toDateString(), 'shift' => null, 'reason' => 'Journée échangée avec un collègue', 'created_by' => $by]);

                return;
            }
        }
    }
}
