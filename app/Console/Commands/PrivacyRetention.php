<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\DataRetention;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;

/**
 * Lists, then with --apply deletes, the personal data past its retention
 * period (RetentionRules). Meant for a scheduled job later (6.9).
 */
class PrivacyRetention extends Command
{
    protected $signature = 'privacy:retention {--apply : Delete what is due (otherwise only list it)}';

    protected $description = 'Apply the personal data retention periods (loi 09-08)';

    public function handle(DataRetention $retention, CurrentCompany $current): int
    {
        // Each company in turn, with its own employees and settings.
        foreach (Company::query()->where('status', '!=', Company::CLOSED)->orderBy('id')->get() as $company) {
            $this->line("<options=bold>{$company->name}</>");
            $current->run($company, fn () => $this->handleCompany($retention));
        }

        return self::SUCCESS;
    }

    private function handleCompany(DataRetention $retention): int
    {
        $due = $retention->due();

        $this->table(['À traiter', 'Nombre'], [
            ['Certificats médicaux', $due['certificates']->count()],
            ['Documents d\'un type gardé moins longtemps', $due['documents']->count()],
            ['Dossiers d\'anciens employés', $due['personal']->count()],
            ['Anonymisations', $due['anonymize']->count()],
            ['Candidatures expirées', $due['candidates']->count()],
        ]);

        if (! $this->option('apply')) {
            $this->line('Rien n\'a été supprimé. Relancez avec --apply pour appliquer.');

            return self::SUCCESS;
        }

        $retention->apply(null);
        $this->info('Conservation appliquée.');

        return self::SUCCESS;
    }
}
