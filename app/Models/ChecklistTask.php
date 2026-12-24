<?php

namespace App\Models;

use App\Enums\ChecklistOwner;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One task of an employee's checklist (roadmap 7.1a). Its owner ticks it:
 * HR for « RH » tasks, the employee's current manager, the employee
 * themself, or the named person. HR may tick any task, except on their own
 * checklist, where they only tick what is theirs as the employee.
 *
 * @property int $checklist_id
 * @property string $title
 * @property ChecklistOwner $owner
 * @property int|null $owner_user_id
 * @property string|null $tied_to
 * @property \Illuminate\Support\Carbon $due_on
 * @property \Illuminate\Support\Carbon|null $done_at
 */
class ChecklistTask extends Model
{
    use BelongsToCompany;

    protected $fillable = ['checklist_id', 'title', 'owner', 'owner_user_id', 'tied_to', 'due_on', 'done_at', 'done_by'];

    /** tied_to: a task that waits for every piece of equipment to be returned (7.6). */
    public const EQUIPMENT = 'equipment';

    /** @var array<string, string> */
    protected $casts = [
        'owner' => ChecklistOwner::class,
        'due_on' => 'date:Y-m-d',
        'done_at' => 'datetime',
    ];

    /** @return BelongsTo<Checklist, $this> */
    public function checklist(): BelongsTo
    {
        return $this->belongsTo(Checklist::class);
    }

    /** @return BelongsTo<User, $this> */
    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /** The person who does it (manager, employee, named person), or null for the HR team. */
    public function assignee(?Checklist $checklist = null): ?User
    {
        $employee = ($checklist ?? $this->checklist)->user;

        return match ($this->owner) {
            ChecklistOwner::Hr => null,
            ChecklistOwner::Manager => $employee?->manager,
            ChecklistOwner::Employee => $employee,
            ChecklistOwner::Person => $this->ownerUser,
        };
    }

    /** Whether this user may tick or untick it. */
    public function canBeTickedBy(User $user, ?Checklist $checklist = null): bool
    {
        $checklist ??= $this->checklist;
        $assignee = $this->assignee($checklist);

        if ($assignee?->is($user)) {
            return true;
        }

        return $user->isHr() && $checklist->user_id !== $user->id;
    }

    /**
     * Equipment the employee still has, for the task that waits for it (7.6):
     * it cannot be ticked before the list is empty.
     *
     * @return list<string>
     */
    public function equipmentOut(?Checklist $checklist = null): array
    {
        $employee = ($checklist ?? $this->checklist)->user;

        return $this->tied_to === self::EQUIPMENT && $this->done_at === null && $employee
            ? EquipmentAssignment::heldBy($employee)->get()->map(fn (EquipmentAssignment $held) => $held->item->label())->all()
            : [];
    }

    /**
     * Open tasks assigned to this person by name or as manager / employee (not
     * the HR team's): what their dashboard lists.
     *
     * @return Builder<ChecklistTask>
     */
    public static function assignedTo(User $user): Builder
    {
        return self::query()
            ->whereNull('done_at')
            ->whereHas('checklist', fn (Builder $checklist) => $checklist->whereNull('completed_at'))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->where('owner', ChecklistOwner::Person)->where('owner_user_id', $user->id))
                ->orWhere(fn (Builder $q) => $q->where('owner', ChecklistOwner::Employee)->whereHas('checklist', fn (Builder $c) => $c->where('user_id', $user->id)))
                ->orWhere(fn (Builder $q) => $q->where('owner', ChecklistOwner::Manager)->whereHas('checklist.user', fn (Builder $u) => $u->where('manager_id', $user->id))))
            ->with(['checklist.user:id,name,manager_id', 'ownerUser:id,name'])
            ->orderBy('due_on');
    }

    /** @return array<string, mixed> */
    public function present(?User $viewer = null, ?Checklist $checklist = null): array
    {
        $checklist ??= $this->checklist;
        $assignee = $this->assignee($checklist);

        return [
            'id' => $this->id,
            'checklist_id' => $this->checklist_id,
            'title' => $this->title,
            'owner' => $this->owner->value,
            'owner_label' => $this->owner === ChecklistOwner::Hr
                ? 'RH'
                : ($assignee->name ?? ($this->owner === ChecklistOwner::Manager ? 'Responsable (aucun)' : 'Personne à désigner')),
            'due_on' => $this->due_on->toDateString(),
            'done_at' => $this->done_at?->toDateString(),
            'done_by' => $this->doer?->name,
            'late' => $this->done_at === null && $this->due_on->lt(today()),
            'can_tick' => $viewer ? $this->canBeTickedBy($viewer, $checklist) : false,
            'employee' => $checklist->user?->name,
            'kind_label' => $checklist->kind->label(),
            'equipment_out' => $this->equipmentOut($checklist),
        ];
    }
}
