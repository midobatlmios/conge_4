<?php

namespace App\Models;

use App\Enums\ChecklistKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An employee's arrival or departure checklist (roadmap 7.1a): the template's
 * tasks copied when HR started it. Complete once every task is done.
 *
 * @property int $user_id
 * @property ChecklistKind $kind
 * @property \Illuminate\Support\Carbon $reference_date
 * @property \Illuminate\Support\Carbon|null $completed_at
 */
class Checklist extends Model
{
    use BelongsToCompany;

    protected $fillable = ['user_id', 'kind', 'reference_date', 'started_by', 'completed_at'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => ChecklistKind::class,
        'reference_date' => 'date:Y-m-d',
        'completed_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ChecklistTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ChecklistTask::class)->orderBy('due_on')->orderBy('id');
    }

    /** @param Builder<Checklist> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at');
    }

    /** Marks it complete when every task is done, open again otherwise. */
    public function refreshCompletion(): void
    {
        $open = $this->tasks()->whereNull('done_at')->exists();
        $this->completed_at = $open ? null : ($this->completed_at ?? now());
        $this->save();
    }

    /**
     * Moves every due date along with a new reference date (the last day changed).
     */
    public function moveTo(string $referenceDate): void
    {
        $days = (int) $this->reference_date->diffInDays(\Illuminate\Support\Carbon::parse($referenceDate), false);
        if ($days === 0) {
            return;
        }
        foreach ($this->tasks as $task) {
            $task->update(['due_on' => $task->due_on->copy()->addDays($days)]);
        }
        $this->update(['reference_date' => $referenceDate]);
    }

    /**
     * As the pages show it, with its tasks; $viewer decides which ones they may tick.
     *
     * @return array<string, mixed>
     */
    public function present(?User $viewer = null): array
    {
        $tasks = $this->tasks->map(fn (ChecklistTask $task) => $task->present($viewer, $this));

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'reference_label' => $this->kind->referenceLabel(),
            'reference_date' => $this->reference_date->toDateString(),
            'completed_at' => $this->completed_at?->toDateString(),
            'done' => $tasks->whereNotNull('done_at')->count(),
            'total' => $tasks->count(),
            'late' => $tasks->where('late', true)->count(),
            'tasks' => $tasks->values()->all(),
        ];
    }
}
