<?php

namespace App\Models;

use App\Enums\EquipmentKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something the company hands out (roadmap 7.6): laptop, phone, badge, car,
 * keys… Out while it has an assignment not returned.
 *
 * @property EquipmentKind $kind
 * @property string $name
 * @property string|null $reference
 * @property \Illuminate\Support\Carbon|null $purchased_on
 * @property float|null $value
 * @property \Illuminate\Support\Carbon|null $retired_on
 */
class EquipmentItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['kind', 'name', 'reference', 'purchased_on', 'value', 'notes', 'retired_on', 'retired_reason'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => EquipmentKind::class,
        'purchased_on' => 'date:Y-m-d',
        'value' => 'float',
        'retired_on' => 'date:Y-m-d',
    ];

    /** @return HasMany<EquipmentAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(EquipmentAssignment::class)->latest('id');
    }

    /**
     * The assignment under way, when someone has it.
     *
     * @return HasOne<EquipmentAssignment, $this>
     */
    public function current(): HasOne
    {
        return $this->hasOne(EquipmentAssignment::class)->whereNull('returned_on');
    }

    /** In stock: neither handed out nor retired. */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('retired_on')->whereDoesntHave('current');
    }

    /** « Ordinateur Dell 5440 (SN-123) », in lists, tasks and PDFs. */
    public function label(): string
    {
        return trim("{$this->kind->label()} {$this->name}").($this->reference ? " ({$this->reference})" : '');
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        $holder = $this->current?->handover;

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'name' => $this->name,
            'reference' => $this->reference,
            'purchased_on' => $this->purchased_on?->toDateString(),
            'value' => $this->value,
            'notes' => $this->notes,
            'retired_on' => $this->retired_on?->toDateString(),
            'retired_reason' => $this->retired_reason,
            'assignment_id' => $this->current?->id,
            'holder_id' => $holder?->user_id,
            'holder' => $holder?->user?->name,
            'holder_left' => $holder?->user?->deactivated_at !== null,
            'handed_on' => $holder?->handed_on->toDateString(),
        ];
    }
}
