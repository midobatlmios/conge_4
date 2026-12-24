<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A public holiday: not counted as a leave day. National (site_id null) or
 * local to one site.
 *
 * @property string $name
 * @property Carbon $date
 * @property bool $recurring
 * @property int|null $site_id
 */
class Holiday extends Model
{
    use BelongsToCompany;

    /**
     * Moroccan fixed public holidays, given to every new company. Stored in
     * leap year 2000 (recurring: only month and day matter).
     */
    public const NATIONAL = [
        '01-01' => 'Nouvel An',
        '01-11' => "Manifeste de l'Indépendance",
        '01-14' => 'Nouvel An amazigh',
        '05-01' => 'Fête du Travail',
        '07-30' => 'Fête du Trône',
        '08-14' => 'Allégeance Oued Eddahab',
        '08-20' => 'Révolution du Roi et du Peuple',
        '08-21' => 'Fête de la Jeunesse',
        // Since 2026 (decrees of January 2026, after the royal announcement of 4 November 2025).
        '10-31' => "Fête de l'Unité",
        '11-06' => 'Marche Verte',
        '11-18' => "Fête de l'Indépendance",
    ];

    protected $fillable = ['name', 'date', 'recurring', 'site_id'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'recurring' => 'boolean',
    ];

    /** @var array<int, list<array{key: string, site_id: int|null}>> Holidays by company. */
    private static array $all = [];

    /** @var array<string, list<string>> Keys by "company:site" (site '' = national only). */
    private static array $keys = [];

    /** The national holidays, for a company just created. */
    public static function seedNational(Company $company): void
    {
        // Bulk insert with the company given: no current company needed.
        static::withoutGlobalScopes()->insert(array_map(fn (string $monthDay, string $name) => [
            'company_id' => $company->id,
            'name' => $name,
            'date' => "2000-{$monthDay}",
            'recurring' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], array_keys(self::NATIONAL), self::NATIONAL));

        static::flushKeys();
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * "MM-DD" for a holiday that repeats every year, "YYYY-MM-DD" for a single date.
     * This is the format LeaveCalculator and the frontend (lib/leave.ts) compare against.
     */
    public function key(): string
    {
        return $this->date->format($this->recurring ? 'm-d' : 'Y-m-d');
    }

    /**
     * Keys of the current company's holidays that apply to a site: the
     * national ones plus the site's own (no site: national only). Cached for
     * the request because working days are counted for every request shown;
     * kept apart per company, cleared on change.
     *
     * @return list<string>
     */
    public static function keys(?int $siteId = null): array
    {
        $companyId = app(CurrentCompany::class)->idOrFail();
        $all = self::$all[$companyId] ??= static::all()->map(fn (Holiday $h) => ['key' => $h->key(), 'site_id' => $h->site_id])->all();

        return self::$keys["{$companyId}:{$siteId}"] ??= array_values(array_map(
            fn (array $h) => $h['key'],
            array_filter($all, fn (array $h) => $h['site_id'] === null || $h['site_id'] === $siteId),
        ));
    }

    public static function flushKeys(): void
    {
        self::$all = [];
        self::$keys = [];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::flushKeys());
        static::deleted(fn () => static::flushKeys());
    }
}
