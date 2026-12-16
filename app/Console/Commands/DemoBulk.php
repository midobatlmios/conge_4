<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Services\CompanyData;
use App\Support\CompanyHost;
use Database\Seeders\BulkDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * Adds many fictional companies full of people and history (BulkDemoSeeder),
 * to see the platform and the app as a busy SaaS. Adds only: the companies
 * already there are kept. --remove takes the bulk companies away again
 * (found by their .bulk.test e-mails). Never runs in production, never sends
 * e-mail.
 */
class DemoBulk extends Command
{
    protected $signature = 'demo:bulk
        {--companies=50 : Combien d’entreprises}
        {--min=20 : Employés au minimum par entreprise}
        {--max=120 : Employés au maximum par entreprise}
        {--seed= : Graine du hasard (même graine, mêmes données)}
        {--remove : Supprimer les entreprises créées par demo:bulk}';

    protected $description = 'Add many fictional companies with people, leave, attendance, reviews and invoices (local only)';

    public function handle(CompanyData $data): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('demo:bulk ne s’exécute jamais en production.');

            return self::FAILURE;
        }

        // Nothing leaves this machine, whatever .env says.
        config(['mail.default' => 'array']);

        return $this->option('remove') ? $this->remove($data) : $this->add();
    }

    private function add(): int
    {
        $companies = (int) $this->option('companies');
        $min = (int) $this->option('min');
        $max = (int) $this->option('max');
        if ($companies < 1 || $companies > 500 || $min < 5 || $max < $min || $max > 1000) {
            $this->error('Valeurs attendues : 1 à 500 entreprises, de 5 à 1000 employés (min ≤ max).');

            return self::FAILURE;
        }

        BulkDemoSeeder::$companies = $companies;
        BulkDemoSeeder::$minPeople = $min;
        BulkDemoSeeder::$maxPeople = $max;
        BulkDemoSeeder::$seed = $this->option('seed') !== null ? (int) $this->option('seed') : random_int(1, 999999);

        $this->info("Création de {$companies} entreprises ({$min} à {$max} employés chacune)…");
        $started = microtime(true);
        $this->call('db:seed', ['--class' => BulkDemoSeeder::class, '--force' => true]);

        $created = Company::whereIn('id', BulkDemoSeeder::$created)->orderBy('id')->get();
        $people = User::withoutGlobalScope(CompanyScope::class)->whereIn('company_id', $created->pluck('id'))->count();

        $this->newLine();
        $this->info(sprintf('%d entreprises, %d personnes, en %d min %02d s. Mot de passe de tous les comptes : %s',
            $created->count(), $people, intdiv((int) (microtime(true) - $started), 60), (int) (microtime(true) - $started) % 60, DemoSeeder::PASSWORD));
        $this->line('Comptes de chaque espace : admin@, rh@, paie@ (dès 40 personnes), manager@ et employe@ {adresse}'.BulkDemoSeeder::MARK);
        $this->table(['Entreprise', 'Statut', 'Espace', 'Administrateur'], $created->take(10)->map(fn (Company $company) => [
            $company->name, $company->status, app(CompanyHost::class)->url($company), 'admin@'.$company->slug.BulkDemoSeeder::MARK,
        ])->all());
        if ($created->count() > 10) {
            $this->line('… et '.($created->count() - 10).' autres : la liste complète est sur la plateforme (Entreprises).');
        }

        return self::SUCCESS;
    }

    private function remove(CompanyData $data): int
    {
        $ids = User::withoutGlobalScope(CompanyScope::class)->where('email', 'like', '%'.BulkDemoSeeder::MARK)->distinct()->pluck('company_id');
        $companies = Company::whereIn('id', $ids)->get();

        if ($companies->isEmpty()) {
            $this->info('Aucune entreprise créée par demo:bulk.');

            return self::SUCCESS;
        }
        if (! $this->option('no-interaction') && ! $this->confirm("Supprimer définitivement {$companies->count()} entreprises créées par demo:bulk et toutes leurs données ?")) {
            return self::FAILURE;
        }

        foreach ($companies as $company) {
            $data->delete($company);
            Invoice::withoutGlobalScopes()->where('company_id', $company->id)->delete();
            $company->delete();
        }

        $this->info("{$companies->count()} entreprises supprimées.");

        return self::SUCCESS;
    }
}
