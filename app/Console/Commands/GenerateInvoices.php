<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Invoice;
use App\Services\InvoiceGenerator;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Makes the companies' due invoices (8.33): monthly ones on the 1st, yearly
 * ones on their anniversary, and the complements for employees added during a
 * paid year. Scheduled every day in routes/console.php; running it again
 * invoices nothing twice.
 */
class GenerateInvoices extends Command
{
    protected $signature = 'invoices:generate {--date= : As if today were this day (Y-m-d)}';

    protected $description = 'Make the invoices that are due (monthly, yearly and yearly complements)';

    public function handle(InvoiceGenerator $generator, CurrentCompany $current): int
    {
        if (CompanyHost::onPremise()) {
            $this->info('Installation sur site : aucune facture.');

            return self::SUCCESS;
        }

        $today = $this->option('date') ? CarbonImmutable::parse($this->option('date')) : CarbonImmutable::today();
        $rows = [];

        // A suspended company (8.30) isn't invoiced meanwhile, nor a closed one (8.36).
        foreach (Company::query()->where('status', Company::ACTIVE)->orderBy('id')->get() as $company) {
            $made = $current->run($company, fn () => $generator->run($company, $today));
            foreach ($made as $invoice) {
                $rows[] = [$invoice->number, $company->name, Invoice::KINDS[$invoice->kind], $invoice->period_start->toDateString().' → '.$invoice->period_end->toDateString(), $invoice->employees, $invoice->amount.' DH'];
            }
        }

        if ($rows === []) {
            $this->info('Aucune facture à établir le '.$today->toDateString().'.');

            return self::SUCCESS;
        }

        $this->table(['Numéro', 'Entreprise', 'Type', 'Période', 'Employés', 'Montant'], $rows);

        return self::SUCCESS;
    }
}
