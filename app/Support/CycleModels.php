<?php

namespace App\Support;

use App\Models\WorkCycle;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use Illuminate\Support\Facades\DB;

/**
 * Ready-made rotations (roadmap 7.10): their shifts, their cycle and one team
 * per step of it, for HR to adapt. Nobody's hours change until people are put
 * in the teams.
 */
final class CycleModels
{
    private const MORNING = ['name' => 'Matin', 'color' => 'amber', 'starts_at' => '06:00', 'ends_at' => '14:00'];

    private const AFTERNOON = ['name' => 'Après-midi', 'color' => 'sky', 'starts_at' => '14:00', 'ends_at' => '22:00'];

    private const NIGHT = ['name' => 'Nuit', 'color' => 'indigo', 'starts_at' => '22:00', 'ends_at' => '06:00'];

    /** Days: the place of a shift in the list, or null for a day off. */
    public const ALL = [
        // Two teams swap mornings and afternoons every week.
        '2x8' => [
            'name' => '2×8', 'weekly' => true, 'works_holidays' => false, 'teams' => 2,
            'shifts' => [self::MORNING, self::AFTERNOON],
            'days' => [0, 0, 0, 0, 0, null, null, 1, 1, 1, 1, 1, null, null],
        ],
        // Three teams: a week of mornings, one of afternoons, one of nights.
        '3x8' => [
            'name' => '3×8', 'weekly' => true, 'works_holidays' => false, 'teams' => 3,
            'shifts' => [self::MORNING, self::AFTERNOON, self::NIGHT],
            'days' => [0, 0, 0, 0, 0, null, null, 1, 1, 1, 1, 1, null, null, 2, 2, 2, 2, 2, null, null],
        ],
        // Four teams, day and night, every day of the year.
        'continu' => [
            'name' => '3×8 continu', 'weekly' => false, 'works_holidays' => true, 'teams' => 4,
            'shifts' => [self::MORNING, self::AFTERNOON, self::NIGHT],
            'days' => [0, 0, 1, 1, 2, 2, null, null],
        ],
    ];

    /** Creates a model, its teams starting from a Monday. */
    public static function create(string $model, string $monday): WorkCycle
    {
        $model = self::ALL[$model];

        return DB::transaction(function () use ($model, $monday) {
            // A shift of that name may exist already, with the company's own hours.
            $shifts = array_map(fn (array $shift) => WorkShift::firstOrCreate(['name' => $shift['name']], $shift)->id, $model['shifts']);
            $cycle = WorkCycle::create([
                'name' => $model['name'],
                'weekly' => $model['weekly'],
                'works_holidays' => $model['works_holidays'],
                'days' => array_map(fn (?int $shift) => $shift === null ? null : $shifts[$shift], $model['days']),
            ]);

            $names = WorkTeam::pluck('name')->map(fn (string $name) => mb_strtolower($name));
            $free = collect(range('A', 'Z'))->map(fn (string $letter) => "Équipe {$letter}")->reject(fn (string $name) => $names->contains(mb_strtolower($name)))->values();
            for ($i = 0; $i < $model['teams']; $i++) {
                $team = WorkTeam::create(['name' => $free[$i] ?? "{$model['name']} ".($i + 1)]);
                $cycle->assign($team, $monday, firstDay: intdiv(count($model['days']), $model['teams']) * $i);
            }

            return $cycle;
        });
    }
}
