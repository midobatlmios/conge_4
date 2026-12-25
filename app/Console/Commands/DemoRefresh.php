<?php

namespace App\Console\Commands;

use App\Enums\ApiPermission;
use App\Enums\Role;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyData;
use App\Services\PrivacyNotices;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/**
 * The public demo (9.5): rebuilds the demo company (status "demo", at
 * demo.{domain}) from DemoSeeder, so visitors always find data dated around
 * today. Only that company is touched: unlike demo:reset, it is safe in
 * production. Scheduled every night in routes/console.php.
 */
class DemoRefresh extends Command
{
    protected $signature = 'demo:refresh';

    protected $description = 'Rebuild the public demo company (demo.{domain}); no other company is touched';

    /** The demo's accounts: their own domain, so they never clash with demo:reset's Atlas (atlas-demo.test). */
    public const DOMAIN = 'demo-atlas.test';

    public function handle(CompanyData $data, CurrentCompany $current): int
    {
        if (CompanyHost::onPremise()) {
            $this->info('Installation sur site : pas de démo.');

            return self::SUCCESS;
        }

        $company = Company::query()->where('slug', CompanyHost::DEMO)->first();

        if ($company !== null && ! $company->isDemo()) {
            $this->error('L’adresse « '.CompanyHost::DEMO.' » appartient à une entreprise qui n’est pas la démo : rien n’est fait.');

            return self::FAILURE;
        }

        if ($company === null) {
            $company = Company::create([
                'name' => 'Atlas Distribution',
                'slug' => CompanyHost::DEMO,
                'status' => Company::DEMO,
                'billing_cycle' => Company::MONTHLY,
            ]);
        } else {
            // Yesterday's visits leave nothing behind (read-only anyway, but sessions and logs go too).
            $data->delete($company);
        }

        $current->run($company, function () use ($company) {
            [$companyId, $domain] = [DemoSeeder::$companyId, DemoSeeder::$domain];
            DemoSeeder::$companyId = $company->id;
            DemoSeeder::$domain = self::DOMAIN;

            try {
                $this->callSilent('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
            } finally {
                [DemoSeeder::$companyId, DemoSeeder::$domain] = [$companyId, $domain];
            }

            $this->apiKey();

            // A fictitious company: visitors go straight in, the notice counts as read.
            $notice = app(PrivacyNotices::class)->current($company);
            User::query()->where('company_id', $company->id)->update(['privacy_acknowledged_at' => now(), 'privacy_notice_number' => $notice->number]);
        });

        // A set-up company: no « Premiers pas » checklist for the visitors.
        $company->forceFill(['setup_dismissed_at' => now()])->save();

        $this->info('Démo publique reconstruite : '.app(CompanyHost::class)->url($company, '/'));

        return self::SUCCESS;
    }

    /** The key that lets anyone try the API (T7), shown in its documentation: the same every night. */
    private function apiKey(): void
    {
        (new ApiKey([
            'name' => 'Essai de l’API',
            'purpose' => 'Montrer l’API à qui veut connecter un logiciel',
            'permissions' => ApiPermission::values(),
            'expires_on' => today()->addMonths((int) config('api.max_months')),
            'created_by' => User::query()->where('role', Role::Admin)->oldest('id')->value('id'),
        ]))->issueForDemo();
    }
}
