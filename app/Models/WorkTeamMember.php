<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\WorkPlanning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone in a team, from a day to another (roadmap 7.10): one team at a time.
 *
 * @property int $work_team_id
 * @property int $user_id
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on Last day in the team
 */
class WorkTeamMember extends Model
{
    use BelongsToCompany;

    protected $fillable = ['work_team_id', 'user_id', 'starts_on', 'ends_on'];

    /** @var array<string, string> */
    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    /** @return BelongsTo<WorkTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(WorkTeam::class, 'work_team_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** In the team on a day, or later. */
    public function scopeNotOver(Builder $query, Carbon|string|null $on = null): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $on ?? today()));
    }

    /** Someone is in no team from a day on: the day before is their last, and what was planned after goes. */
    public static function endFrom(int $userId, string $from): void
    {
        static::query()->where('user_id', $userId)->whereDate('starts_on', '>=', $from)->delete();
        static::query()->where('user_id', $userId)->notOver($from)->update(['ends_on' => Carbon::parse($from)->subDay()->toDateString()]);
        app(WorkPlanning::class)->flush(); // no model events above
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(WorkPlanning::class)->flush());
        static::deleted(fn () => app(WorkPlanning::class)->flush());
    }
}
