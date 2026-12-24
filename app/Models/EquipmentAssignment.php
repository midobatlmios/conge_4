<?php

namespace App\Models;

use App\Enums\EquipmentCondition;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of a handover (roadmap 7.6), until it is returned (or lost).
 *
 * @property int $equipment_handover_id
 * @property int $equipment_item_id
 * @property EquipmentCondition $condition_out
 * @property \Illuminate\Support\Carbon|null $returned_on
 * @property EquipmentCondition|null $condition_in
 */
class EquipmentAssignment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['equipment_handover_id', 'equipment_item_id', 'condition_out', 'returned_on', 'condition_in', 'return_notes', 'returned_to'];

    /** @var array<string, string> */
    protected $casts = [
        'condition_out' => EquipmentCondition::class,
        'returned_on' => 'date:Y-m-d',
        'condition_in' => EquipmentCondition::class,
    ];

    /** @return BelongsTo<EquipmentHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(EquipmentHandover::class, 'equipment_handover_id');
    }

    /** @return BelongsTo<EquipmentItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(EquipmentItem::class, 'equipment_item_id');
    }

    /**
     * What an employee still has.
     *
     * @return Builder<self>
     */
    public static function heldBy(User $user): Builder
    {
        return self::query()->with('item')->whereNull('returned_on')
            ->whereHas('handover', fn (Builder $handover) => $handover->where('user_id', $user->id))
            ->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->item->label(),
            'condition_out' => $this->condition_out->label(),
            'returned_on' => $this->returned_on?->toDateString(),
            'condition_in' => $this->condition_in?->label(),
            'lost' => $this->condition_in === EquipmentCondition::Lost,
            'return_notes' => $this->return_notes,
        ];
    }
}
