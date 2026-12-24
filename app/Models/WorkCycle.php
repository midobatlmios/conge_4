<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\ShiftTimes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sequence of shifts and days off that repeats (« 3×8 », roadmap 7.10):
 * whole weeks, or any number of days for teams that relay each other without a
 * stop. Teams follow it through a WorkPeriod, which keeps its own copy.
 *
 * @property string $name
 * @property bool $weekly
 * @property list<int|null> $days
 * @property bool $works_holidays
 */
class WorkCycle extends Model
{
    use BelongsToCompany;

    /** Longest cycle: 8 weeks. */
    public const MAX_DAYS = 56;

    protected $fillable = ['name', 'weekly', 'days', 'works_holidays'];

    /** @var array<string, string> */
    protected $casts = ['weekly' => 'boolean', 'days' => 'array', 'works_holidays' => 'boolean'];

    /** @return HasMany<WorkPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(WorkPeriod::class);
    }

    /**
     * A team (or everyone without one) follows it from a day on, until a day
     * or until a later period.
     *
     * @param  int  $firstDay  the day of the cycle to begin with, from 0
     */
    public function assign(?WorkTeam $team, string $from, ?string $to = null, int $firstDay = 0): WorkPeriod
    {
        return $this->periods()->create([
            'work_team_id' => $team?->id,
            'starts_on' => $from,
            'ends_on' => $to,
            'first_day' => $firstDay,
            'versions' => [$this->snapshot($from)],
        ]);
    }

    /** Its days change from a day on where it is followed; the days before stay as they were. */
    public function applyFrom(string $from): void
    {
        foreach ($this->periods()->notOver($from)->get() as $period) {
            $period->revise($from, fn (array $version) => $this->snapshot($version['from']));
        }
    }

    /**
     * The cycle and its hours as they are now, for a period to keep.
     *
     * @return array<string, mixed>
     */
    public function snapshot(string $from): array
    {
        $ids = array_values(array_unique(array_filter($this->days)));

        return [
            'from' => $from,
            'name' => $this->name,
            'weekly' => $this->weekly,
            'works_holidays' => $this->works_holidays,
            'days' => $this->days,
            'shifts' => WorkShift::findMany($ids)->mapWithKeys(fn (WorkShift $shift) => [$shift->id => $shift->snapshot()])->all(),
        ];
    }

    /** @return list<ShiftTimes|null> Its days, with their hours. */
    public function shifts(): array
    {
        $shifts = WorkShift::findMany(array_unique(array_filter($this->days)))->keyBy('id')->map->times();

        return array_map(fn (?int $id) => $id === null ? null : ($shifts[$id] ?? null), $this->days);
    }
}
