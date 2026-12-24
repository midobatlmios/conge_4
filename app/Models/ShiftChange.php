<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\WorkPlanning;
use App\Support\ShiftTimes;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person's day that differs from their usual hours (roadmap 7.10): other
 * hours, a day off, or a shift on a day off. Swapped, it is an ordinary
 * working day; « extra », it comes on top and is paid as overtime.
 *
 * @property int $user_id
 * @property Carbon $date
 * @property int|null $work_shift_id
 * @property array<string, mixed>|null $shift WorkShift::snapshot(); null: a day off
 * @property bool $extra
 * @property string|null $reason
 */
class ShiftChange extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'date', 'work_shift_id', 'shift', 'extra', 'reason', 'created_by'];

    /** @var array<string, string> */
    protected $casts = ['date' => 'date:Y-m-d', 'shift' => 'array', 'extra' => 'boolean'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Its hours; null: a day off. */
    public function times(): ?ShiftTimes
    {
        return $this->shift === null ? null : ShiftTimes::from($this->shift);
    }

    /**
     * Whose days someone may change: HR everyone's, a manager or today's
     * delegate those of their team; nobody their own.
     *
     * @return Closure(User): bool
     */
    public static function allowedFor(User $viewer): Closure
    {
        $managers = $viewer->isHr() ? null : [$viewer->id, ...$viewer->delegatingManagerIds()];

        return fn (User $person) => ! $viewer->is($person) && ($managers === null || in_array($person->manager_id, $managers, true));
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(WorkPlanning::class)->flush());
        static::deleted(fn () => app(WorkPlanning::class)->flush());
    }
}
