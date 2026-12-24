<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * First step on a client's own server (deploy/on-premise): names the company
 * the migrations created and opens its first Administrateur account. Only
 * once: refused as soon as the company has an account.
 */
class InstallOnPremise extends Command
{
    protected $signature = 'app:install
        {--company= : The company\'s name}
        {--name= : The first Administrateur\'s name}
        {--email= : Their e-mail address}
        {--password-stdin : Read the password from standard input (scripts) instead of asking}';

    protected $description = 'On a client\'s own server: name the company and create its first Administrateur';

    public function handle(CurrentCompany $current): int
    {
        if (! CompanyHost::onPremise()) {
            $this->error('Réservé à une installation sur site (APP_ON_PREMISE=true). En ligne, une entreprise s\'inscrit elle-même.');

            return self::FAILURE;
        }

        $company = Company::query()->findOrFail(Company::FIRST);

        return $current->run($company, function () use ($company) {
            if (User::query()->exists()) {
                $this->error("« {$company->name} » a déjà des comptes : l'installation est déjà faite.");

                return self::FAILURE;
            }

            $data = [
                'company' => trim((string) ($this->option('company') ?? text('Nom de l\'entreprise', required: true))),
                'name' => trim((string) ($this->option('name') ?? text('Nom du premier administrateur', required: true))),
                'email' => strtolower(trim((string) ($this->option('email') ?? text('Son adresse e-mail', required: true)))),
                'password' => $this->option('password-stdin') ? rtrim((string) fgets(STDIN), "\r\n") : password('Son mot de passe (12 caractères minimum)', required: true),
            ];

            $validator = Validator::make($data, [
                'company' => ['required', 'string', 'max:150'],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                // Longer than the default for employees: this account can do everything.
                'password' => ['required', 'string', Password::min(12)],
            ], attributes: ['company' => 'nom de l\'entreprise', 'name' => 'nom', 'email' => 'adresse e-mail', 'password' => 'mot de passe']);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }

            if (! $this->option('password-stdin') && $data['password'] !== password('Confirmez le mot de passe', required: true)) {
                $this->error('Les mots de passe ne correspondent pas.');

                return self::FAILURE;
            }

            DB::transaction(function () use ($company, $data) {
                $company->update(['name' => $data['company'], 'slug' => CompanyHost::slugFor($data['company'])]);
                CompanySetting::updateOrCreate([], ['name' => $data['company']]);
                (new User)->forceFill([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => Role::Admin,
                    'locale' => 'fr',
                ])->save();
            });

            $this->info("« {$data['company']} » est prête. Administrateur : {$data['email']}");
            $this->line('Connexion : '.route('login'));

            return self::SUCCESS;
        });
    }
}
