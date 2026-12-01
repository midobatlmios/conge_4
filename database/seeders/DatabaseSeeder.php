<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with local development accounts.
     *
     * Safe to run more than once: existing accounts are left untouched.
     * Every account uses the password "password" — development only.
     */
    public function run(): void
    {
        // Seeded data belongs to company #1.
        app(CurrentCompany::class)->set(Company::FIRST);
        $this->createAccount('admin@example.com', 'Admin', Role::Admin);
        $this->createAccount('rh@example.com', 'RH', Role::Hr);
        $this->createAccount('paie@example.com', 'Paie', Role::Payroll);
        $this->createAccount('test@example.com', 'Test User', Role::User);
    }

    private function createAccount(string $email, string $name, Role $role): void
    {
        if (User::where('email', $email)->exists()) {
            return;
        }

        (new User)->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => 'password', // hashed by the model's "hashed" cast
            'role' => $role,
            'email_verified_at' => now(),
            'privacy_acknowledged_at' => now(),
        ])->save();
    }
}
