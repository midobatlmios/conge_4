<?php

namespace App\Models;

use App\Enums\ChecklistKind;
use App\Enums\ChecklistOwner;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One task of the company's arrival or departure template (roadmap 7.1a).
 *
 * @property ChecklistKind $kind
 * @property string $title
 * @property ChecklistOwner $owner
 * @property int|null $owner_user_id
 * @property string|null $tied_to
 * @property int $due_days
 */
class ChecklistTemplateItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['kind', 'title', 'owner', 'owner_user_id', 'tied_to', 'due_days'];

    /** @var array<string, string> */
    protected $casts = [
        'kind' => ChecklistKind::class,
        'owner' => ChecklistOwner::class,
        'due_days' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * The current company's template for a kind, in due order. A company that
     * has no template yet (new, or before 7.1a) gets the default one.
     *
     * @return Collection<int, self>
     */
    public static function forKind(ChecklistKind $kind): Collection
    {
        if (! static::query()->exists()) {
            foreach (ChecklistKind::cases() as $each) {
                foreach ($each->defaults() as $item) {
                    [$title, $owner, $days] = $item;
                    static::create(['kind' => $each, 'title' => $title, 'owner' => $owner, 'due_days' => $days, 'tied_to' => $item[3] ?? null]);
                }
            }
        }

        return self::with('ownerUser:id,name')->where('kind', $kind)->orderBy('due_days')->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'title' => $this->title,
            'owner' => $this->owner->value,
            'owner_user_id' => $this->owner_user_id,
            'owner_label' => $this->owner === ChecklistOwner::Person ? ($this->ownerUser->name ?? 'Personne à désigner') : $this->owner->label(),
            'due_days' => $this->due_days,
            'tied_to' => $this->tied_to,
        ];
    }
}
