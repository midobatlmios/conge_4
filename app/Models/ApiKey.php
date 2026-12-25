<?php

namespace App\Models;

use App\Enums\ApiPermission;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * A program connected to the company's space (T7): its key reads the API
 * (routes/api.php), only what its permissions say, until it expires or the
 * Administrateur revokes it. The row is kept after that: it says who received
 * people's data.
 *
 * The key itself, "rhk_{prefix}_{secret}", is shown once: only the hash of its
 * secret is stored.
 *
 * @property string $name
 * @property string $purpose
 * @property string|null $provider who runs the program; null: the company itself
 * @property list<string> $permissions ApiPermission values
 * @property string $prefix
 * @property \Illuminate\Support\Carbon $expires_on the last day it works
 * @property \Illuminate\Support\Carbon|null $cndp_authorised_on
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property \Illuminate\Support\Carbon|null $last_used_at
 */
class ApiKey extends Model
{
    use BelongsToCompany;

    public const ACTIVE = 'active';

    public const EXPIRED = 'expired';

    public const REVOKED = 'revoked';

    /** The public demo's key, printed in the documentation: always the same prefix. */
    public const DEMO_PREFIX = 'demo';

    protected $fillable = ['name', 'purpose', 'provider', 'permissions', 'expires_on', 'cndp_authorised_on', 'created_by'];

    protected $hidden = ['secret_hash'];

    /** @var array<string, string> */
    protected $casts = [
        'permissions' => 'array',
        'expires_on' => 'date:Y-m-d',
        'cndp_authorised_on' => 'date:Y-m-d',
        'revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    /** Saves a new key and returns its text: the only time it can be read. */
    public function issue(): string
    {
        return $this->saveWith(Str::lower(Str::random(10)), Str::random(40));
    }

    /**
     * The public demo's key (demo:refresh rebuilds it every night). Not a
     * secret, and the same every day: made from APP_KEY, so it is in no file.
     */
    public function issueForDemo(): string
    {
        return $this->saveWith(self::DEMO_PREFIX, self::demoSecret());
    }

    /** The demo's key as the documentation prints it, when there is a demo. */
    public static function demoText(): ?string
    {
        $key = self::query()->withoutGlobalScope(CompanyScope::class)->where('prefix', self::DEMO_PREFIX)->first();

        return $key?->state() === self::ACTIVE ? self::text(self::DEMO_PREFIX, self::demoSecret()) : null;
    }

    /** The key someone sent, whatever its state and its company; null when it is not one of ours. */
    public static function findByText(#[SensitiveParameter] string $text): ?self
    {
        if (preg_match('/^rhk_([a-z0-9]{4,20})_([A-Za-z0-9]{40})$/D', $text, $parts) !== 1) {
            return null;
        }

        // No company yet: the key is what names it.
        $key = self::query()->withoutGlobalScope(CompanyScope::class)->where('prefix', $parts[1])->first();

        return $key !== null && hash_equals($key->secret_hash, self::hash($parts[2])) ? $key : null;
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => self::REVOKED,
            $this->expires_on->lt(today()) => self::EXPIRED,
            default => self::ACTIVE,
        };
    }

    public function allows(ApiPermission $permission): bool
    {
        return in_array($permission->value, $this->permissions, true);
    }

    /** What it reads, in words: "Employés, Demandes de congé". */
    public function permissionsText(): string
    {
        return collect(ApiPermission::cases())->filter($this->allows(...))->map(fn (ApiPermission $permission) => $permission->label())->implode(', ');
    }

    public function revoke(User $by): void
    {
        $this->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id])->save();
    }

    /** @param Builder<ApiKey> $query */
    public function scopeWorking(Builder $query): void
    {
        $query->whereNull('revoked_at')->whereDate('expires_on', '>=', today());
    }

    /** @return HasMany<ApiKeyUsage, $this> */
    public function usages(): HasMany
    {
        return $this->hasMany(ApiKeyUsage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    private function saveWith(string $prefix, #[SensitiveParameter] string $secret): string
    {
        $this->forceFill(['prefix' => $prefix, 'secret_hash' => self::hash($secret)])->save();

        return self::text($prefix, $secret);
    }

    private static function text(string $prefix, #[SensitiveParameter] string $secret): string
    {
        return "rhk_{$prefix}_{$secret}";
    }

    /** 40 random characters cannot be guessed: a fast hash is enough. */
    private static function hash(#[SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }

    private static function demoSecret(): string
    {
        return substr(hash_hmac('sha256', 'the public demo\'s API key', (string) config('app.key')), 0, 40);
    }
}
