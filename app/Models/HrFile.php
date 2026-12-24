<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file HR attached to one of its records (App\Models\Concerns\HasHrFiles),
 * on the private disk. Not the employee's document folder, which the employee
 * and Paie can read.
 *
 * @property string|null $title
 * @property string $original_name
 * @property string $path
 * @property string $mime_type
 */
class HrFile extends Model
{
    use BelongsToCompany;

    public const DISK = 'uploads';

    protected $fillable = ['title', 'original_name', 'path', 'mime_type', 'size', 'uploaded_by'];

    // The storage path is internal.
    protected $hidden = ['path'];

    protected static function booted(): void
    {
        static::deleted(fn (HrFile $file) => Storage::disk(self::DISK)->delete($file->path));
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'name' => $this->original_name,
            'added_on' => $this->created_at?->toDateString(),
        ];
    }
}
