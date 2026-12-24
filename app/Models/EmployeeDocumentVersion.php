<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file that a newer version replaced in an employee's folder
 * (EmployeeDocument::replaceFile()). The current file is on the document
 * itself. Read by HR and Paie; the employee gets them in their data export.
 *
 * @property int $employee_document_id
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $added_at
 * @property \Illuminate\Support\Carbon|null $document_date
 * @property \Illuminate\Support\Carbon|null $expires_on
 * @property string $original_name
 * @property string $path
 * @property string $mime_type
 * @property int $size
 */
class EmployeeDocumentVersion extends Model
{
    use BelongsToCompany;

    protected $fillable = ['employee_document_id', 'version', 'uploaded_by', 'added_at', 'document_date', 'expires_on', 'original_name', 'path', 'mime_type', 'size'];

    // The storage path is internal.
    protected $hidden = ['path'];

    /** @var array<string, string> */
    protected $casts = ['version' => 'integer', 'added_at' => 'datetime', 'document_date' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        static::deleted(fn (self $version) => Storage::disk(EmployeeDocument::DISK)->delete($version->path));
    }

    /** @return BelongsTo<EmployeeDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'employee_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
