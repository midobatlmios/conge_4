<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One finished Excel import (T10) and what became of its rows:
 * read = created + updated + unchanged + rejected. The rejected rows are kept
 * as a file (they hold personal data) until imports:prune deletes it.
 *
 * @property int|null $user_id
 * @property string $file_name
 * @property string $file_hash
 * @property int $read_count
 * @property int $created_count
 * @property int $updated_count
 * @property int $unchanged_count
 * @property int $rejected_count
 * @property string|null $rejects_path
 * @property \Illuminate\Support\Carbon $created_at
 */
class EmployeeImportRun extends Model
{
    use BelongsToCompany;

    public const DISK = 'uploads';

    /** Files waiting between the dry run and the import, in the company's folder. */
    public const DIRECTORY = 'imports';

    public const REJECTS_DIRECTORY = 'imports/rejets';

    public const KEEP_REJECTS_DAYS = 30;

    protected $fillable = [
        'user_id', 'file_name', 'file_hash', 'read_count', 'created_count', 'updated_count', 'unchanged_count', 'rejected_count', 'rejects_path',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasRejects(): bool
    {
        return $this->rejects_path !== null;
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->created_at->toIso8601String(),
            'user' => $this->user?->name,
            'file_name' => $this->file_name,
            'read' => $this->read_count,
            'creates' => $this->created_count,
            'updates' => $this->updated_count,
            'unchanged' => $this->unchanged_count,
            'errors' => $this->rejected_count,
            'has_rejects' => $this->hasRejects(),
        ];
    }
}
