<?php

namespace App\Services;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\ApiKeyUsage;
use App\Models\PersonalDataAccess;
use Illuminate\Support\Facades\DB;

/**
 * What connected programs do (T7): every call is counted, by key, day and kind
 * of data. The access log, where nothing is ever deleted, gets one entry for
 * each key's first successful reading of the day of each kind of data: a
 * program calling every five minutes would drown everything else.
 */
class ApiUsage
{
    /** @param  string  $resource  the kind of data, as in the routes' names: employees, leaves… */
    public function record(ApiKey $key, string $resource, bool $failed, ?string $ip): void
    {
        $day = ['api_key_id' => $key->id, 'day' => today()->toDateString(), 'resource' => $resource];
        $usage = fn () => ApiKeyUsage::query()->where($day)->toBase();
        $count = fn (): int => $usage()->incrementEach(['calls' => 1, 'failed' => $failed ? 1 : 0]);

        if ($count() === 0) {
            // The first call of the day; another one may be writing the same row right now.
            ApiKeyUsage::query()->withoutGlobalScopes()->insertOrIgnore(['company_id' => $key->company_id, ...$day]);
            $count();
        }

        if ($failed) {
            return;
        }

        // Whoever turns « logged » on writes the entry: one, even with calls at the same time.
        if ($kind = ApiPermission::tryFrom($resource)) {
            DB::transaction(function () use ($usage, $key, $kind) {
                if ($usage()->where('logged', false)->update(['logged' => true]) === 1) {
                    PersonalDataAccess::record(null, null, 'api_read', "{$key->name} : {$this->read($key, $kind)}");
                }
            });
        }

        // At most once a minute; not through the model: updated_at says when the key was changed.
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            ApiKey::query()->whereKey($key->id)->toBase()->update(['last_used_at' => now(), 'last_ip' => $ip]);
        }
    }

    /** "demandes de congé, avec le motif". */
    private function read(ApiKey $key, ApiPermission $kind): string
    {
        $withReasons = in_array($kind, [ApiPermission::Leaves, ApiPermission::Absences], true) && $key->allows(ApiPermission::Reasons);

        return mb_strtolower($kind->label()).($withReasons ? ', avec le motif' : '');
    }
}
