<?php

namespace App\Services;

use App\Models\PersonalDataAccess;
use App\Support\AuditCheck;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use stdClass;

/**
 * Makes the access log (PersonalDataAccess) tamper-proof (T3): in each
 * company, entries are numbered 1, 2, 3… and each one's hash covers its
 * content and the previous entry's hash, so changing, removing or adding one
 * breaks the chain from there. audit_chains keeps where each log ends.
 *
 * The hashes are keyed (HMAC) with a key derived from APP_KEY: someone with
 * the database alone cannot recompute them. This detects tampering, it does
 * not prevent it: whoever holds both the database and APP_KEY could rebuild
 * the chain, and an older copy of both tables put back would still hold. The
 * last hash in an exported Excel file is what proves that.
 *
 * Works on the tables directly, always for one explicit company: the nightly
 * check runs outside any company.
 */
class AuditChain
{
    private const ENTRIES = 'personal_data_accesses';

    private const CHAINS = 'audit_chains';

    /** Numbers, seals and saves a new entry, which must have its company. */
    public function append(PersonalDataAccess $entry): void
    {
        DB::transaction(function () use ($entry) {
            $end = $this->lockEnd((int) $entry->company_id);

            $entry->forceFill([
                'number' => $end->last_number + 1,
                'previous_hash' => $end->last_hash,
                // Set here, once it is this entry's turn: dates follow the numbers.
                'created_at' => now(),
            ]);
            $entry->hash = $this->hash((object) $entry->getAttributes(), $this->key());
            $entry->save();

            $end->last_number = $entry->number;
            $end->last_hash = $entry->hash;
            $this->saveEnd($end);
        }, 3);
    }

    /** Reads a company's whole log and says whether it holds, or where it first breaks. */
    public function check(int $companyId): AuditCheck
    {
        // One transaction: an entry written meanwhile is in both tables or in neither.
        return DB::transaction(function () use ($companyId) {
            $end = DB::table(self::CHAINS)->where('company_id', $companyId)->first();
            $keys = [$this->key(), ...array_map($this->derive(...), config('app.previous_keys', []))];
            $count = 0;
            $previous = null;

            $result = function (?string $reason = null, ?int $number = null, ?string $at = null) use (&$count, &$previous, $end) {
                return new AuditCheck($count, $previous, $end?->started_at, (int) ($end->sealed_count ?? 0), $reason, $number, $at);
            };

            foreach ($this->entries($companyId)->lazyById(1000, 'number') as $entry) {
                $expected = $count + 1;

                if ((int) $entry->number > (int) ($end->last_number ?? 0)) {
                    // Past the recorded end; if there is also a gap, the gap comes first.
                    return (int) $entry->number === $expected
                        ? $result(AuditCheck::ADDED, $expected, $entry->created_at)
                        : $result(AuditCheck::MISSING, $expected);
                }
                if ((int) $entry->number > $expected) {
                    return $result(AuditCheck::MISSING, $expected);
                }
                if ($entry->previous_hash !== $previous || ! $this->matches($entry->hash, $keys, fn (string $key) => $this->hash($entry, $key))) {
                    return $result(AuditCheck::CHANGED, (int) $entry->number, $entry->created_at);
                }

                $count++;
                $previous = $entry->hash;
            }

            if ($end === null) {
                return $result();
            }
            if ($count < (int) $end->last_number) {
                return $result(AuditCheck::CUT, $count + 1);
            }
            if ($end->last_hash !== $previous || ! $this->matches($end->seal, $keys, fn (string $key) => $this->seal($end, $key))) {
                return $result(AuditCheck::END_CHANGED, $count);
            }

            return $result();
        });
    }

    /** For the migration: chains the entries written before the log was sealed. */
    public function sealExisting(int $companyId): void
    {
        if (DB::table(self::CHAINS)->where('company_id', $companyId)->exists()) {
            throw new LogicException("The log of company {$companyId} is already sealed.");
        }

        DB::transaction(function () use ($companyId) {
            $end = $this->lockEnd($companyId);

            foreach ($this->entries($companyId)->lazyById(1000) as $entry) {
                $entry->number = $end->last_number + 1;
                $entry->previous_hash = $end->last_hash;
                $entry->hash = $this->hash($entry, $this->key());
                DB::table(self::ENTRIES)->where('id', $entry->id)->update([
                    'number' => $entry->number, 'previous_hash' => $entry->previous_hash, 'hash' => $entry->hash,
                ]);

                $end->last_number = $entry->number;
                $end->last_hash = $entry->hash;
            }

            $end->sealed_count = $end->last_number;
            $this->saveEnd($end);
        });
    }

    private function entries(int $companyId): \Illuminate\Database\Query\Builder
    {
        return DB::table(self::ENTRIES)->where('company_id', $companyId);
    }

    /** The end of the company's log, locked until the transaction is over: one entry at a time. */
    private function lockEnd(int $companyId): stdClass
    {
        $chain = DB::table(self::CHAINS)->where('company_id', $companyId);

        if (! (clone $chain)->exists()) {
            $end = (object) ['company_id' => $companyId, 'last_number' => 0, 'last_hash' => null, 'sealed_count' => 0, 'started_at' => now()->format('Y-m-d H:i:s')];
            // Another request may be starting it too: whoever comes second waits below.
            DB::table(self::CHAINS)->insertOrIgnore([...(array) $end, 'seal' => $this->seal($end, $this->key())]);
        }

        return $chain->lockForUpdate()->first() ?? throw new RuntimeException("No audit chain for company {$companyId}.");
    }

    private function saveEnd(stdClass $end): void
    {
        DB::table(self::CHAINS)->where('company_id', $end->company_id)->update([
            'last_number' => $end->last_number,
            'last_hash' => $end->last_hash,
            'sealed_count' => $end->sealed_count,
            'seal' => $this->seal($end, $this->key()),
        ]);
    }

    /** Never change what is covered, or its order: every existing entry would look altered. */
    private function hash(stdClass $entry, string $key): string
    {
        $id = fn (int|string|null $value) => $value === null ? null : (int) $value;

        return $this->sign([
            'entry', (int) $entry->company_id, (int) $entry->number, $id($entry->actor_id), $id($entry->subject_id),
            $entry->action, $entry->detail, $entry->ip, $entry->created_at, $entry->previous_hash,
        ], $key);
    }

    /** Same rule as hash(). */
    private function seal(stdClass $end, string $key): string
    {
        return $this->sign(['end', (int) $end->company_id, (int) $end->last_number, $end->last_hash, (int) $end->sealed_count, $end->started_at], $key);
    }

    /** @param  list<int|string|null>  $values */
    private function sign(array $values, string $key): string
    {
        return hash_hmac('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $key);
    }

    /**
     * @param  list<string>  $keys
     * @param  callable(string): string  $expected
     */
    private function matches(?string $hash, array $keys, callable $expected): bool
    {
        foreach ($keys as $key) {
            if (hash_equals($expected($key), (string) $hash)) {
                return true;
            }
        }

        return false;
    }

    private function key(): string
    {
        return $this->derive((string) config('app.key'));
    }

    /** A key of its own, so the log's hashes say nothing about APP_KEY's other uses. */
    private function derive(string $appKey): string
    {
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is not set: the access log cannot be sealed.');
        }

        return hash_hmac('sha256', 'audit-log', $appKey, true);
    }
}
