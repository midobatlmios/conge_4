<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\WorkPlanning;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * People who work the same hours (roadmap 7.10). A team may be one person: a
 * part-timer, a night guard.
 *
 * @property string $name
 */
class WorkTeam extends Model
{
    use BelongsToCompany;

    protected $fillable = ['name'];

    /** @return HasMany<WorkTeamMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(WorkTeamMember::class);
    }

    /** @return HasMany<WorkPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(WorkPeriod::class);
    }

    /** Someone joins from a day on, and leaves any other team from that day. */
    public function join(User|int $user, string $from): void
    {
        $userId = $user instanceof User ? $user->id : $user;

        DB::transaction(function () use ($userId, $from) {
            WorkTeamMember::endFrom($userId, $from);
            $this->members()->create(['user_id' => $userId, 'starts_on' => $from]);
        });
    }

    protected static function booted(): void
    {
        static::deleted(fn () => app(WorkPlanning::class)->flush());
    }
}
