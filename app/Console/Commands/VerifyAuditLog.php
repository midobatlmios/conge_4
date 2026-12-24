<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\AuditChain;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Checks that nobody changed the companies' access logs (T3). Scheduled every
 * night in routes/console.php: a broken log is reported to the platform.
 */
class VerifyAuditLog extends Command
{
    protected $signature = 'audit:verify {--company= : Only this company (its id or its slug)}';

    protected $description = 'Check that the access logs have not been tampered with';

    public function handle(AuditChain $chain): int
    {
        $only = (string) $this->option('company');
        $companies = Company::query()->where('status', '!=', Company::CLOSED)
            ->when($only !== '', fn ($query) => ctype_digit($only) ? $query->whereKey((int) $only) : $query->where('slug', $only))
            ->orderBy('id')->get();

        if ($only !== '' && $companies->isEmpty()) {
            $this->error("Entreprise introuvable : {$only}.");

            return self::FAILURE;
        }

        $broken = 0;
        foreach ($companies as $company) {
            $check = $chain->check($company->id);
            $line = "{$company->name} (#{$company->id}) — {$check->message()}";

            if ($check->intact()) {
                $this->info($line);

                continue;
            }

            $broken++;
            $this->error($line);
            report(new RuntimeException("Access log of company {$company->id} broken at entry {$check->brokenNumber} ({$check->reason})."));
        }

        return $broken === 0 ? self::SUCCESS : self::FAILURE;
    }
}
