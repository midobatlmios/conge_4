<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A document in an employee's folder. Stored on the private "local" disk; only
 * EmployeeDocumentController serves it: HR (Admin, RH, Paie) and the employee
 * themself. The row holds the current file; replaceFile() keeps the ones
 * before it in EmployeeDocumentVersion.
 *
 * @property int $user_id
 * @property DocumentCategory $category
 * @property string|null $title
 * @property \Illuminate\Support\Carbon|null $document_date signed or issued on
 * @property \Illuminate\Support\Carbon|null $expires_on
 * @property list<string>|null $tags
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $file_added_at
 * @property string $original_name
 * @property string $path
 * @property string $mime_type
 * @property int $size
 */
class EmployeeDocument extends Model
{
    use BelongsToCompany;

    public const DISK = 'uploads';

    protected $fillable = ['user_id', 'uploaded_by', 'category', 'title', 'document_date', 'expires_on', 'tags', 'version', 'file_added_at', 'original_name', 'path', 'mime_type', 'size'];

    public const MAX_TAGS = 10;

    // The storage path is internal.
    protected $hidden = ['path', 'search'];

    /** @var array<string, string> */
    protected $casts = [
        'category' => DocumentCategory::class,
        'document_date' => 'date:Y-m-d',
        'expires_on' => 'date:Y-m-d',
        // Accents as they are, not \u00c9: MariaDB compares the text when filtering by tag.
        'tags' => 'json:unicode',
        'version' => 'integer',
        'file_added_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (EmployeeDocument $document) {
            $document->file_added_at ??= now();
            $document->setAttribute('search', self::searchable([$document->title, $document->category->label(), ...($document->tags ?? []), $document->original_name]));
        });
        // One by one, so each older file leaves the disk with its row.
        static::deleting(fn (EmployeeDocument $document) => $document->versions()->get()->each->delete());
        // The file goes with its record.
        static::deleted(fn (EmployeeDocument $document) => Storage::disk(self::DISK)->delete($document->path));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<EmployeeDocumentVersion, $this> The files replaced, newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(EmployeeDocumentVersion::class)->orderByDesc('version');
    }

    /** Its title, or its type: how the pages and the access log call it. */
    public function label(): string
    {
        return $this->title ?: $this->category->label();
    }

    /**
     * A newer file takes the place of the current one, which is kept.
     *
     * @param  array{path: string, original_name: string, mime_type: string, size: int, uploaded_by: int, document_date: string|null, expires_on: string|null}  $file
     */
    public function replaceFile(array $file): void
    {
        DB::transaction(function () use ($file) {
            // One at a time: two replacements must not both keep the same file.
            $current = self::query()->lockForUpdate()->findOrFail($this->id);
            $current->versions()->create([
                ...$current->only(['version', 'uploaded_by', 'document_date', 'expires_on', 'original_name', 'path', 'mime_type', 'size']),
                'added_at' => $current->file_added_at,
            ]);
            $current->update([...$file, 'version' => $current->version + 1, 'file_added_at' => now()]);
        });
        $this->refresh();
    }

    /**
     * Lower case, without accents: "Diplôme" is found with "diplome".
     *
     * @param  array<int, string|null>  $texts
     */
    public static function searchable(array $texts): string
    {
        return Str::lower(Str::ascii(implode(' ', array_filter($texts))));
    }

    /** @return list<string> Tags already used in the company, for suggestions and the filter. */
    public static function knownTags(): array
    {
        return self::query()->whereNotNull('tags')->get(['id', 'tags'])
            ->flatMap(fn (EmployeeDocument $document) => $document->tags ?? [])
            ->unique()->sortBy(fn (string $tag) => self::searchable([$tag]))->values()->all();
    }

    /**
     * Without repeats, and written as the company already writes them
     * ("Visa" when someone types "visa").
     *
     * @param  array<int, string|null>  $tags
     * @return list<string>|null
     */
    public static function cleanTags(array $tags): ?array
    {
        $known = collect(self::knownTags())->keyBy(fn (string $tag) => self::searchable([$tag]));

        return collect($tags)->map(fn (?string $tag) => Str::squish((string) $tag))->filter()
            ->map(fn (string $tag) => $known[self::searchable([$tag])] ?? $tag)
            ->unique(fn (string $tag) => self::searchable([$tag]))->values()->all() ?: null;
    }

    /** 'expired', 'soon' (within the alert window) or null. */
    public function expiry(): ?string
    {
        return match (true) {
            $this->expires_on === null => null,
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(config('conge.document_expiry_alert_days'))) => 'soon',
            default => null,
        };
    }

    /** @return array<string, mixed> As the folder and the search page show it. */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'title' => $this->title,
            'document_date' => $this->document_date?->toDateString(),
            'expires_on' => $this->expires_on?->toDateString(),
            'expiry' => $this->expiry(),
            'tags' => $this->tags ?? [],
            'version' => $this->version,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'created_at' => ($this->file_added_at ?? $this->created_at)->toDateString(),
        ];
    }

    /**
     * Expired, or expiring within the alert window (config conge.document_expiry_alert_days).
     *
     * @param  Builder<EmployeeDocument>  $query
     */
    public function scopeNeedsRenewal(Builder $query): void
    {
        $query->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', today()->addDays(config('conge.document_expiry_alert_days')));
    }
}
