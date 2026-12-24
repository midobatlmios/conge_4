<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHrFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Items handed to an employee on one day (roadmap 7.6): one paper to sign for
 * all of them, and its signed copy.
 *
 * @property int $user_id
 * @property \Illuminate\Support\Carbon $handed_on
 * @property string|null $notes
 */
class EquipmentHandover extends Model
{
    use BelongsToCompany, HasHrFiles;

    protected $fillable = ['user_id', 'handed_on', 'handed_by', 'notes'];

    /** @var array<string, string> */
    protected $casts = ['handed_on' => 'date:Y-m-d'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    /** @return HasMany<EquipmentAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(EquipmentAssignment::class)->orderBy('id');
    }

    /** Equipment is not confidential: HR may also sign out their own laptop. */
    public function canBeHandledBy(User $viewer): bool
    {
        return $viewer->isHr();
    }

    public function accessAction(): string
    {
        return 'equipment';
    }

    public function accessLabel(): string
    {
        return "Remise de matériel du {$this->handed_on->format('d/m/Y')}";
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'handed_on' => $this->handed_on->toDateString(),
            'notes' => $this->notes,
            'items' => $this->assignments->map->present()->all(),
            'files' => $this->files->map->present()->all(),
        ];
    }
}
