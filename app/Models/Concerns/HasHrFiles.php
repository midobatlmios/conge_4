<?php

namespace App\Models\Concerns;

use App\Models\HrFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * For a record HR attaches files to (signed copy, certificate): a
 * disciplinary case, an equipment handover, a medical visit or an accident.
 * Its files are deleted with it. canBeHandledBy() decides who may open, add
 * and remove them.
 *
 * @mixin Model
 *
 * @property int $user_id
 * @property User|null $user
 */
trait HasHrFiles
{
    public static function bootHasHrFiles(): void
    {
        // One by one, so each file leaves the disk with its row.
        static::deleting(fn (Model $record) => $record->files()->get()->each->delete());
    }

    /** @return MorphMany<HrFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(HrFile::class, 'attachable')->oldest('id');
    }

    /** Admin and RH, never for themselves: someone else in HR does it. */
    public function canBeHandledBy(User $viewer): bool
    {
        return $viewer->isHr() && $this->user_id !== $viewer->id;
    }

    /** The PersonalDataAccess action that covers this record. */
    abstract public function accessAction(): string;

    /** What the record is called in the access log. */
    abstract public function accessLabel(): string;
}
