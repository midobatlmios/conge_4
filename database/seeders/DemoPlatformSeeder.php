<?php

namespace Database\Seeders;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\InvoiceGenerator;
use App\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The demo platform (8.37), after DemoSeeder built Atlas Distribution: nine
 * more fictional companies of different sizes, cycles and situations, a year
 * of their invoices (made by the real InvoiceGenerator, day by day) and
 * payments, and a platform administrator, so the platform's dashboard, list
 * and company pages show realistic numbers:
 *
 * - Atlas Distribution: 27 people, monthly, a customer for 13 months, pays on time.
 * - Riad Conseil: 7 people, yearly, grew during its year (a complement).
 * - Clinique Al Andalous: 18 people, monthly, late payer: read-only space.
 * - Boulangeries Zitoun: 10 people, monthly, nobody signed in for 40 days ("à risque").
 * - Studio Nour: 3 people, signed up this month (no invoice yet), welcome checklist still open.
 * - Sahara Logistique: 80 people, monthly, a year a customer, 3 left.
 * - Hôtel Mogador: 42 people, yearly, a complement for 4 joiners.
 * - École Les Orangers: 33 people, yearly, its year renews next month.
 * - Textile Souss: 61 people, monthly, suspended by the platform 12 days ago.
 * - Oasis Pharma: 24 people, monthly, a customer for 3 months.
 *
 * From 20 people, each department has a manager (Chef de service).
 *
 * Dates are relative to today. Every company account uses the password
 * "password"; the platform administrator signs in on admin.{domain}.
 */
class DemoPlatformSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@plateforme-demo.test';

    public const ADMIN_PASSWORD = 'demo-plateforme';

    private const FIRST_NAMES = ['Youssef', 'Fatima', 'Mohamed', 'Khadija', 'Hassan', 'Salma', 'Omar', 'Meryem', 'Ayoub', 'Hajar', 'Karim', 'Soukaina', 'Ilyas', 'Asmae', 'Badr', 'Houda', 'Anouar', 'Loubna', 'Driss', 'Rim', 'Tarik', 'Siham', 'Mounir', 'Yasmine', 'Ismail', 'Nawal', 'Zakaria', 'Btissam'];

    private const LAST_NAMES = ['Alami', 'Bennis', 'Chafik', 'Doukkali', 'El Fassi', 'Filali', 'Guessous', 'Hajji', 'Iraqi', 'Jebli', 'Kabbaj', 'Laraki', 'Mernissi', 'Naji', 'Ouali', 'Rhazali', 'Sebti', 'Tahiri', 'Wahbi', 'Zniber', 'Amrani', 'Berrada', 'Cherkaoui', 'Squalli'];

    private CurrentCompany $current;

    public function run(): void
    {
        mt_srand(837);
        $this->current = app(CurrentCompany::class);
        $today = CarbonImmutable::today();

        PlatformAdmin::query()->updateOrCreate(['email' => self::ADMIN_EMAIL], ['name' => 'Équipe plateforme', 'password' => self::ADMIN_PASSWORD]);

        $atlas = $this->atlas($today->startOfMonth()->subMonthsNoOverflow(13)->addDays(3));

        $companies = [
            $atlas,
            $this->company('Riad Conseil', 'riad-conseil', 'Rabat', Company::YEARLY, $today->subMonthsNoOverflow(8)->subDays(11), 5, [3 => 2], ['Conseil', 'Administration']),
            $this->company('Clinique Al Andalous', 'clinique-andalous', 'Tanger', Company::MONTHLY, $today->subMonthsNoOverflow(7)->subDays(4), 15, [2 => 2, 5 => 1], ['Soins', 'Accueil', 'Administration'], leaving: 1),
            $this->company('Boulangeries Zitoun', 'boulangeries-zitoun', 'Fès', Company::MONTHLY, $today->subMonthsNoOverflow(10)->subDays(20), 10, [], ['Production', 'Vente'], idleDays: 40),
            $this->company('Studio Nour', 'studio-nour', 'Marrakech', Company::MONTHLY, $today->subDays(min(6, $today->day - 1)), 3, [], ['Création'], newcomer: true),
            // Larger companies, with managers in each department.
            $this->company('Sahara Logistique', 'sahara-logistique', 'Casablanca', Company::MONTHLY, $today->subMonthsNoOverflow(12)->subDays(9), 70, [4 => 5, 9 => 5], ['Entrepôt', 'Transport', 'Commercial', 'Administration'], leaving: 3),
            $this->company('Hôtel Mogador', 'hotel-mogador', 'Essaouira', Company::YEARLY, $today->subMonthsNoOverflow(5)->subDays(8), 38, [2 => 4], ['Réception', 'Restauration', 'Entretien', 'Administration']),
            $this->company('École Les Orangers', 'ecole-orangers', 'Meknès', Company::YEARLY, $today->subMonthsNoOverflow(11)->subDays(2), 30, [6 => 3], ['Enseignement', 'Vie scolaire', 'Administration']),
            $this->company('Textile Souss', 'textile-souss', 'Agadir', Company::MONTHLY, $today->subMonthsNoOverflow(9)->subDays(15), 55, [3 => 6], ['Production', 'Qualité', 'Logistique', 'Administration'], leaving: 4),
            $this->company('Oasis Pharma', 'oasis-pharma', 'Oujda', Company::MONTHLY, $today->subMonthsNoOverflow(3)->subDays(5), 22, [1 => 2], ['Dépôt', 'Livraison', 'Administration']),
        ];

        $this->invoices($companies, $today);
        $this->payments($today, late: $companies[2]);

        // One suspended by the platform 12 days ago (8.30): its space shows "Espace suspendu".
        $companies[8]->forceFill(['status' => Company::SUSPENDED, 'suspended_at' => now()->subDays(12)])->save();
    }

    /** DemoSeeder's company, made a customer since $signedUp with a busy space. */
    private function atlas(CarbonImmutable $signedUp): Company
    {
        $atlas = Company::findOrFail(Company::FIRST);
        $atlas->forceFill([
            'created_at' => $signedUp->setTime(10, 12),
            'terms_accepted_at' => $signedUp->setTime(10, 12),
            'setup_dismissed_at' => $signedUp->addDays(2),
            'last_active_at' => now()->subMinutes(25),
        ])->save();

        $this->current->run($atlas, function () {
            foreach (User::query()->whereIn('role', [Role::Admin, Role::Hr, Role::Payroll])->get() as $user) {
                $user->forceFill(['last_login_at' => now()->subHours(mt_rand(1, 72))])->save();
            }
            foreach (User::query()->where('role', Role::User)->inRandomOrder()->limit(12)->get() as $user) {
                $user->forceFill(['last_login_at' => now()->subDays(mt_rand(0, 20))->subMinutes(mt_rand(0, 600))])->save();
            }
        });

        return $atlas;
    }

    /**
     * A smaller company: its settings, departments, an Administrateur, an RH
     * and employees; $joins adds people N months after sign-up; $leaving
     * people left during the last months; some leave and clock-ins.
     *
     * @param  array<int, int>  $joins  months after sign-up => people hired then
     * @param  list<string>  $departments
     */
    private function company(string $name, string $slug, string $city, string $cycle, CarbonImmutable $signedUp, int $staff, array $joins, array $departments, int $leaving = 0, ?int $idleDays = null, bool $newcomer = false): Company
    {
        $company = Company::create(['name' => $name, 'slug' => $slug, 'billing_cycle' => $cycle]);
        $company->forceFill([
            'created_at' => $signedUp->setTime(mt_rand(8, 18), mt_rand(0, 59)),
            'billing_year_starts_on' => $cycle === Company::YEARLY ? $signedUp->toDateString() : null,
            'terms_accepted_at' => $signedUp,
            'setup_dismissed_at' => $newcomer ? null : $signedUp->addDays(mt_rand(1, 5)),
            'last_active_at' => $idleDays ? now()->subDays($idleDays)->subHours(3) : now()->subMinutes(mt_rand(5, 300)),
        ])->save();

        $this->current->run($company, function () use ($company, $slug, $city, $signedUp, $staff, $joins, $departments, $leaving, $idleDays, $newcomer) {
            CompanySetting::create([
                'name' => $company->name,
                'legal_form' => 'SARL',
                'address' => mt_rand(3, 180).', avenue Mohammed V',
                'city' => $city,
                'email' => 'contact@'.$slug.'.test',
                'ice' => sprintf('00%07d00%04d', mt_rand(1000000, 9999999), mt_rand(10, 99)),
                'signatory_name' => null,
                'brand_color' => ['#0F766E', '#7C3AED', '#B45309', '#BE123C'][mt_rand(0, 3)],
            ]);
            $departmentIds = collect($departments)->map(fn (string $department) => Department::create(['name' => $department])->id)->all();

            // Everyone of the sign-up day, then those who joined later.
            $hires = array_fill(0, $staff, $signedUp);
            foreach ($joins as $months => $count) {
                array_push($hires, ...array_fill(0, $count, $signedUp->addMonthsNoOverflow($months)->addDays(mt_rand(0, 20))));
            }

            $domain = $slug.'.test';
            $people = [];
            foreach ($hires as $i => $joined) {
                $role = match ($i) {
                    0 => Role::Admin,
                    1 => Role::Hr,
                    default => Role::User,
                };
                $first = self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)];
                $last = self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
                $user = new User;
                $user->forceFill([
                    'name' => "{$first} {$last}",
                    'email' => match ($role) {
                        Role::Admin => 'admin@'.$domain,
                        Role::Hr => 'rh@'.$domain,
                        default => Str::slug("{$first}.{$last}", '.').'.'.($i + 1).'@'.$domain,
                    },
                    'password' => DemoSeeder::PASSWORD,
                    'role' => $role,
                    'email_verified_at' => $joined,
                    'privacy_acknowledged_at' => $joined->addDay()->min(now()),
                    'matricule' => sprintf('%s-%03d', Str::upper(Str::substr($slug, 0, 3)), $i + 1),
                    'department_id' => $departmentIds[$i % count($departmentIds)],
                    'job_title' => $role === Role::Admin ? 'Gérant(e)' : ($role === Role::Hr ? 'Responsable RH' : 'Employé(e)'),
                    // Those of the sign-up day were already there; later ones are new hires.
                    'hire_date' => ($i < $staff ? $joined->subMonthsNoOverflow(mt_rand(0, 40)) : $joined)->toDateString(),
                    'created_at' => $joined->setTime(mt_rand(8, 18), mt_rand(0, 59)),
                    'last_login_at' => $idleDays
                        ? now()->subDays($idleDays + mt_rand(0, 30))
                        : (mt_rand(1, 100) <= ($i < 2 ? 100 : 60) ? now()->subDays(mt_rand(0, $newcomer ? 5 : 25))->subMinutes(mt_rand(0, 600)) : null),
                ])->save();
                $people[] = $user;
            }

            // From 20 people: in each department, the first employee manages the others.
            if ($staff >= 20) {
                $managers = [];
                foreach (array_slice($people, 2) as $user) {
                    if (! isset($managers[$user->department_id])) {
                        $managers[$user->department_id] = $user;
                        $user->forceFill(['job_title' => 'Chef de service'])->save();
                    } else {
                        $user->forceFill(['manager_id' => $managers[$user->department_id]->id])->save();
                    }
                }
            }

            // Some left in the last weeks (their account is closed, still billed the month they left).
            foreach (array_slice($people, 2, $leaving) as $user) {
                $user->forceFill(['deactivated_at' => now()->subDays(mt_rand(20, 50))])->save();
            }

            $this->activity($people, $signedUp, $idleDays);
        });

        return $company;
    }

    /**
     * Leave requests month after month and, for the last weeks, clock-ins:
     * what the platform's usage table counts. Nothing in the last $idleDays.
     *
     * @param  list<User>  $people
     */
    private function activity(array $people, CarbonImmutable $signedUp, ?int $idleDays): void
    {
        $until = now()->toImmutable()->subDays($idleDays ?? 0);

        foreach ($people as $person) {
            $from = CarbonImmutable::parse($person->created_at)->max($signedUp);
            for ($day = $from->addDays(mt_rand(5, 25)); $day->lessThan($until); $day = $day->addDays(mt_rand(25, 70))) {
                $start = $day->addDays(mt_rand(7, 30));
                $demande = new Demande;
                $demande->forceFill([
                    'user_id' => $person->id,
                    'type_conge' => LeaveType::Annual,
                    'date_debut' => $start->toDateString(),
                    'date_fin' => $start->addDays(mt_rand(0, 4))->toDateString(),
                    'start_half' => false,
                    'end_half' => false,
                    'date_demande' => $day->toDateString(),
                    'etat' => $start->isPast() ? LeaveStatus::Accepted : LeaveStatus::Pending,
                    'created_at' => $day->setTime(mt_rand(8, 18), mt_rand(0, 59)),
                ])->save();
            }

            if ($idleDays !== null || $person->deactivated_at !== null) {
                continue;
            }
            for ($day = now()->toImmutable()->subDays(45)->max($from); $day->lessThan(today()); $day = $day->addDay()) {
                if ($day->isWeekend() || mt_rand(1, 100) <= 15) {
                    continue;
                }
                AttendanceRecord::create([
                    'user_id' => $person->id,
                    'date' => $day->toDateString(),
                    'clock_in' => sprintf('%02d:%02d', mt_rand(8, 9), mt_rand(0, 59)),
                    'clock_out' => sprintf('%02d:%02d', mt_rand(17, 18), mt_rand(0, 59)),
                ]);
            }
        }
    }

    /**
     * The invoices since each company signed up, made as the daily command
     * would have: every 1st of the month and, for yearly companies, every
     * month-day of their anniversary.
     *
     * @param  list<Company>  $companies
     */
    private function invoices(array $companies, CarbonImmutable $today): void
    {
        $generator = app(InvoiceGenerator::class);
        $days = collect();
        foreach ($companies as $company) {
            $start = $company->created_at->toImmutable()->startOfDay();
            for ($day = $start->startOfMonth()->addMonth(); $day->lessThanOrEqualTo($today); $day = $day->addMonth()) {
                $days->push($day->toDateString());
            }
            if ($company->billing_cycle === Company::YEARLY) {
                for ($day = $start; $day->lessThanOrEqualTo($today); $day = $day->addMonthNoOverflow()) {
                    $days->push($day->toDateString());
                }
            }
        }

        foreach ($days->unique()->sort() as $day) {
            foreach ($companies as $company) {
                if ($company->created_at->toDateString() <= $day) {
                    $this->current->run($company, fn () => $generator->run($company, CarbonImmutable::parse($day)));
                }
            }
        }
    }

    /**
     * Paid a few days after they were issued; the latest ones not due yet
     * still to pay. The late payer hasn't paid for two months: its space is
     * read-only (8.35).
     */
    private function payments(CarbonImmutable $today, Company $late): void
    {
        $methods = ['virement', 'virement', 'virement', 'cheque', 'carte'];

        foreach (Invoice::withoutGlobalScopes()->orderBy('id')->get() as $invoice) {
            $unpaid = $invoice->company_id === $late->id
                ? $invoice->issued_on->greaterThanOrEqualTo($today->startOfMonth()->subMonthsNoOverflow(2))
                : $invoice->due_on->greaterThanOrEqualTo($today) && mt_rand(1, 100) <= 70;
            if ($unpaid) {
                continue;
            }

            $method = $methods[mt_rand(0, count($methods) - 1)];
            $invoice->markPaid(
                $invoice->issued_on->toImmutable()->addDays(mt_rand(2, $invoice->company_id === $late->id ? 25 : 12))->min($today)->toDateString(),
                $method,
                $method === 'carte' ? null : Str::upper(Str::substr($method, 0, 3)).'-'.mt_rand(100000, 999999),
                'Équipe plateforme',
            );
        }
    }
}
