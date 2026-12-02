<?php

namespace Database\Seeders;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Demande;
use App\Models\Department;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;

/**
 * Accounts for the end-to-end tests (tests/e2e). Run on the throwaway e2e
 * database only: `php artisan migrate:fresh --seed --seeder=E2eSeeder --env=e2e`.
 * Every company account uses the password "password". Company #1 holds the
 * main accounts; company B ("Entreprise Bêta") and a platform administrator
 * serve the multi-company specs (8.38).
 */
class E2eSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const PLATFORM_EMAIL = 'plateforme@e2e.test';

    public const PLATFORM_PASSWORD = 'plateforme-e2e';

    public function run(): void
    {
        // Seeded data belongs to company #1.
        app(CurrentCompany::class)->set(Company::FIRST);
        $department = Department::create(['name' => 'Comptabilité']);

        $this->account('admin@e2e.test', 'Amal Admin', Role::Admin, ['hire_date' => '2012-01-02']);
        $this->account('rh@e2e.test', 'Rachid RH', Role::Hr, ['hire_date' => '2015-01-05']);
        $manager = $this->account('manager@e2e.test', 'Meryem Responsable', Role::User, [
            'hire_date' => '2018-03-01',
            'department_id' => $department->id,
            'job_title' => 'Cheffe comptable',
        ]);
        $this->account('employe@e2e.test', 'Elias Employé', Role::User, [
            'hire_date' => '2020-09-01',
            'department_id' => $department->id,
            'job_title' => 'Comptable',
            'manager_id' => $manager->id,
            'matricule' => 'E2E-001',
        ]);

        $this->secondCompany();

        // The platform administration (admin.localhost:8001).
        PlatformAdmin::create(['name' => 'Paula Plateforme', 'email' => self::PLATFORM_EMAIL, 'password' => self::PLATFORM_PASSWORD]);
    }

    /**
     * Company B (entreprise-b.localhost:8001) with its own people and a leave
     * request, for the isolation specs: nothing of it may show in company #1.
     */
    private function secondCompany(): void
    {
        $company = Company::create(['name' => 'Entreprise Bêta', 'slug' => 'entreprise-b']);

        app(CurrentCompany::class)->run($company, function () {
            $department = Department::create(['name' => 'Atelier Bêta']);
            $this->account('admin@b.e2e.test', 'Bachir Bêta', Role::Admin, ['hire_date' => '2016-01-04']);
            $employee = $this->account('employe@b.e2e.test', 'Bérénice Bêta', Role::User, [
                'hire_date' => '2019-05-06',
                'department_id' => $department->id,
                'matricule' => 'B-001',
            ]);

            $request = new Demande;
            $request->forceFill([
                'user_id' => $employee->id, 'type_conge' => LeaveType::Annual, 'etat' => LeaveStatus::Pending,
                'date_demande' => now()->toDateString(), 'date_debut' => now()->addMonth()->toDateString(), 'date_fin' => now()->addMonth()->addDay()->toDateString(),
                'start_half' => false, 'end_half' => false, 'comment' => 'Demande de l\'entreprise Bêta',
            ])->save();
        });
    }

    /** @param array<string, mixed> $record */
    private function account(string $email, string $name, Role $role, array $record): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD, // hashed by the model's "hashed" cast
            'role' => $role,
            'email_verified_at' => now(),
            'privacy_acknowledged_at' => now(),
            // In the app since long ago, so last year's unused days carry over.
            'created_at' => now()->subYears(3),
            ...$record,
        ])->save();

        return $user;
    }
}
