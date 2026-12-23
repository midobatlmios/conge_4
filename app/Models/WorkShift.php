<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\ShiftTimes;
use Illuminate\Database\Eloquent\Model;

/**
 * The hours of a working day (« Matin », « Nuit », roadmap 7.10), used to
 * build cycles and to change someone's day.
 *
 * @property string $name
 * @property string $color
 * @property string $starts_at HH:MM
 * @property string $ends_at HH:MM; at or before the start: on the next day
 * @property string|null $break_start
 * @property string|null $break_end
 */
class WorkShift extends Model
{
    use BelongsToCompany;

    /** Colors on the planning (components/planning/planning.ts has their classes). */
    public const COLORS = ['amber', 'sky', 'indigo', 'emerald', 'rose', 'violet', 'orange', 'slate'];

    protected $fillable = ['name', 'color', 'starts_at', 'ends_at', 'break_start', 'break_end'];

    public function times(): ShiftTimes
    {
        return ShiftTimes::from($this->snapshot());
    }

    /**
     * What a period or a changed day keeps of it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->only(['name', 'color', 'starts_at', 'ends_at', 'break_start', 'break_end']);
    }

    /**
     * Its hours change from a day on, in the cycles being followed and in the
     * days changed to it; the days before keep the hours they had.
     */
    public function applyFrom(string $from): void
    {
        foreach (WorkPeriod::query()->notOver($from)->get() as $period) {
            $period->revise($from, fn (array $version) => isset($version['shifts'][$this->id])
                ? [...$version, 'shifts' => array_replace($version['shifts'], [$this->id => $this->snapshot()])]
                : $version);
        }

        ShiftChange::query()->where('work_shift_id', $this->id)->whereDate('date', '>=', $from)->get()
            ->each->update(['shift' => $this->snapshot()]);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return ['id' => $this->id, ...$this->snapshot(), ...$this->times()->present()];
    }
}
