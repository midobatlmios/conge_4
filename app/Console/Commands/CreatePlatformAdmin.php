<?php

namespace App\Console\Commands;

use App\Models\PlatformAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates an administrator of the platform (8.28), who signs in on
 * admin.{domain}. Run again with the same e-mail to change the password.
 * There is no sign-up or "forgotten password" page for these accounts.
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:admin {email? : The administrator\'s e-mail address} {--name= : Display name}';

    protected $description = 'Create a platform administrator (or change their password)';

    public function handle(): int
    {
        $email = strtolower(trim((string) ($this->argument('email') ?? text('Adresse e-mail', required: true))));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }

        $admin = PlatformAdmin::query()->where('email', $email)->first();

        if ($admin !== null && ! confirm("{$email} est déjà administrateur. Changer son mot de passe ?", default: false)) {
            return self::SUCCESS;
        }

        $name = $admin?->name ?? (string) ($this->option('name') ?? text('Nom', default: 'Administrateur', required: true));

        $password = password('Mot de passe (12 caractères minimum)', required: true);
        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::min(12)]]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        if ($password !== password('Confirmez le mot de passe', required: true)) {
            $this->error('Les mots de passe ne correspondent pas.');

            return self::FAILURE;
        }

        $admin ??= new PlatformAdmin(['email' => $email]);
        $admin->fill(['name' => $name, 'password' => $password])->save();

        $this->info(($admin->wasRecentlyCreated ? 'Administrateur créé' : 'Mot de passe changé').' : '.$email);
        $this->line('Connexion : '.route('platform.login'));

        return self::SUCCESS;
    }
}
