<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\WorkPlanning;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A cycle followed by a team, or by everyone without a team (no team), from
 * a day on (roadmap 7.10). The period that started last wins: a new one
 * replaces the previous from its first day, and one with an end (Ramadan, a
 * busy month) hands back to it afterwards.
 *
 * It keeps the cycle and its hours by the day they apply from (versions), so
 * the days already worked never change: revise().
 *
 * @property int|null $work_team_id
 * @property int|null $work_cycle_id
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int $first_day Day of the cycle on starts_on, from 0
 * @property list<array<string, mixed>> $versions WorkCycle::snapshot(), oldest first
 */
class WorkPeriod extends Model
{
    use BelongsToCompany;

    protected $fillable = ['work_team_id', 'work_cycle_id', 'starts_on', 'ends_on', 'first_day', 'versions'];

    /** @var array<string, string> */
    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'first_day' => 'integer', 'versions' => 'array'];

    /** @return BelongsTo<WorkTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(WorkTeam::class, 'work_team_id');
    }

    /** @return BelongsTo<WorkCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(WorkCycle::class, 'work_cycle_id');
    }

    /** Still followed on a day, or later. */
    public function scopeNotOver(Builder $query, Carbon|string|null $on = null): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $on ?? today()));
    }

    /**
     * Changes what it plans from a day on; the days before keep their hours.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $change  gets a version, returns it changed (or as it is)
     */
    public function revise(string $from, Closure $change): void
    {
        $from = max($from, $this->starts_on->toDateString());
        $versions = [];

        foreach ($this->versions as $i => $version) {
            $next = $this->versions[$i + 1]['from'] ?? null;
            $changed = $change($version);

            // == and not ===: a JSON column gives its keys back in another order.
            if ($changed == $version || ($next !== null && $next <= $from)) {
                $versions[] = $version; // not concerned, or over by then

                continue;
            }
            if ($version['from'] < $from) {
                $versions[] = $version;
            }
            $versions[] = [...$changed, 'from' => max($version['from'], $from)];
        }

        $this->update(['versions' => $versions]);
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(WorkPlanning::class)->flush());
        static::deleted(fn () => app(WorkPlanning::class)->flush());
    }
}
