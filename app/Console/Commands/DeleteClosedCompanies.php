<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyData;
use Illuminate\Console\Command;

/**
 * Deletes the data of accounts closed billing.closure_days ago (8.36).
 * Only the company row stays, status "closed", with the platform's invoices
 * to it; its subdomain is freed. Scheduled every day in routes/console.php.
 */
class DeleteClosedCompanies extends Command
{
    protected $signature = 'companies:delete-closed {--dry-run : List the companies due, without deleting}';

    protected $description = 'Delete the data of closed company accounts whose time is up';

    public function handle(CompanyData $data): int
    {
        $due = Company::query()->whereNull('closed_at')->whereNotNull('deletion_on')
            ->whereDate('deletion_on', '<=', today())->orderBy('id')->get();

        if ($due->isEmpty()) {
            $this->info('Aucun compte à supprimer.');

            return self::SUCCESS;
        }

        foreach ($due as $company) {
            if ($this->option('dry-run')) {
                $this->line("À supprimer : {$company->name} (#{$company->id}), fermeture demandée par {$company->closure_requested_by}.");

                continue;
            }

            $data->delete($company);
            $company->forceFill([
                'status' => Company::CLOSED,
                'closed_at' => now(),
                // The subdomain goes back to the pool: its old address shows "not found".
                'slug' => 'ferme-'.$company->id,
                'leave_settings' => null,
                'payroll_settings' => null,
                'retention_settings' => null,
                'cndp_steps' => null,
                'support_access_until' => null,
            ])->save();

            $this->info("Données supprimées : {$company->name} (#{$company->id}).");
        }

        return self::SUCCESS;
    }
}
