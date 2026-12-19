<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Reminders;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;

/**
 * Sends the morning reminders (managers, HR summary, data protection notice).
 * Scheduled each working day in routes/console.php.
 */
class SendReminders extends Command
{
    protected $signature = 'reminders:send {--dry-run : List what would be sent, without sending}';

    protected $description = 'Send the daily reminders (requests waiting, HR summary, data protection notice)';

    public function handle(Reminders $reminders, CurrentCompany $current): int
    {
        // Each company in turn, with its own employees and settings; none for
        // a suspended (8.30) or closed (8.36) one.
        foreach (Company::query()->where('status', Company::ACTIVE)->orderBy('id')->get() as $company) {
            $this->line("<options=bold>{$company->name}</>");
            $current->run($company, fn () => $this->handleCompany($reminders));
        }

        return self::SUCCESS;
    }

    private function handleCompany(Reminders $reminders): int
    {
        $done = $reminders->run(send: ! $this->option('dry-run'));

        if ($done['skipped']) {
            $this->info($done['skipped']);

            return self::SUCCESS;
        }

        $this->table(['Rappel', $this->option('dry-run') ? 'À envoyer' : 'Envoyés'], [
            ['Responsables (demandes à valider)', $done['managers']],
            ['Résumé RH', $done['hr']],
            ['Notice de protection des données', $done['notice']],
            ['Prévision des soldes (octobre)', $done['forecast']],
        ]);

        return self::SUCCESS;
    }
}
