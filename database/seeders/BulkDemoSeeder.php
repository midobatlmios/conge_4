<?php

namespace Database\Seeders;

use App\Enums\AttestationStatus;
use App\Enums\AttestationType;
use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AttestationIssuer;
use App\Services\InvoiceGenerator;
use App\Services\LeaveCalculator;
use App\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\GeneratesLeaveHistory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Many fictional customer companies at once (`php artisan demo:bulk`), to see
 * the platform as a busy SaaS: each one with its sector's departments, jobs
 * and salaries, 20 to 120 people with personal data, contracts, a folder, a
 * year of leave (within the rules, see GeneratesLeaveHistory), attendance,
 * annual reviews, attestations, then invoices and payments.
 *
 * Every e-mail ends in .bulk.test (that is how demo:bulk --remove finds them);
 * the logins of each company are admin@, rh@, paie@, manager@ and employe@
 * {slug}.bulk.test, password "password". Names and companies are made up.
 */
class BulkDemoSeeder extends Seeder
{
    use GeneratesLeaveHistory;

    /** The e-mail domain of the bulk companies ends with this. */
    public const MARK = '.bulk.test';

    /** Set by demo:bulk before running. */
    public static int $companies = 50;

    public static int $minPeople = 20;

    public static int $maxPeople = 120;

    public static int $seed = 9006;

    /** @var list<int> Ids of the companies made by this run. */
    public static array $created = [];

    /**
     * Sector => names, departments with their jobs [title, category, min, max salary].
     * The first job of each department is its manager.
     */
    private const SECTORS = [
        'Distribution' => [
            'names' => ['Nakhil Distribution', 'Argane Négoce', 'Medina Distribution', 'Sebou Négoce', 'Atlas Approvisionnement'],
            'departments' => [
                'Commercial' => [['Directeur commercial', 'cadre', 22000, 35000], ['Commercial terrain', 'employe', 7000, 12000], ['Assistante commerciale', 'employe', 5500, 8000]],
                'Logistique' => [['Responsable logistique', 'cadre', 16000, 25000], ['Magasinier', 'ouvrier', 3500, 4800], ['Cariste', 'ouvrier', 3800, 5000], ['Chauffeur livreur', 'ouvrier', 4000, 5200]],
                'Administration' => [['Responsable administratif', 'cadre', 14000, 22000], ['Comptable', 'employe', 7500, 12000]],
            ],
        ],
        'Clinique' => [
            'names' => ['Clinique Les Palmiers', 'Clinique Al Amal', 'Polyclinique Ennour', 'Clinique Assalam', 'Centre médical Al Wafa'],
            'departments' => [
                'Soins' => [['Cadre de santé', 'cadre', 15000, 22000], ['Infirmier(ère)', 'employe', 6500, 10000], ['Aide-soignant(e)', 'employe', 4000, 5500]],
                'Bloc opératoire' => [['Responsable du bloc', 'cadre', 18000, 26000], ['Infirmier(ère) de bloc', 'employe', 8000, 11500]],
                'Accueil' => [['Responsable accueil', 'employe', 7000, 9500], ['Agent(e) d’accueil', 'employe', 3800, 5000]],
                'Administration' => [['Directeur administratif', 'cadre', 20000, 30000], ['Comptable', 'employe', 7500, 11000]],
            ],
        ],
        'Boulangerie' => [
            'names' => ['Boulangeries Al Khobz', 'Pâtisserie Les Amandiers', 'Maison Zahra', 'Boulangerie du Souk', 'Fournil Tafilalet'],
            'departments' => [
                'Production' => [['Chef boulanger', 'employe', 7000, 10000], ['Boulanger', 'ouvrier', 3500, 5000], ['Pâtissier', 'ouvrier', 3800, 5500]],
                'Vente' => [['Responsable de magasin', 'employe', 6000, 8500], ['Vendeur(se)', 'employe', 3300, 4200]],
                'Administration' => [['Gérant(e) adjoint(e)', 'cadre', 12000, 18000], ['Comptable', 'employe', 6500, 9000]],
            ],
        ],
        'Conseil' => [
            'names' => ['Cèdre Conseil', 'Kasbah Advisory', 'Horizon Audit', 'Majorelle Consulting', 'Oudaya Partners'],
            'departments' => [
                'Conseil' => [['Associé(e)', 'cadre', 35000, 55000], ['Consultant(e) senior', 'cadre', 20000, 30000], ['Consultant(e)', 'cadre', 12000, 19000]],
                'Audit' => [['Manager audit', 'cadre', 24000, 34000], ['Auditeur(rice)', 'cadre', 11000, 17000]],
                'Administration' => [['Office manager', 'employe', 8000, 12000], ['Assistante', 'employe', 5000, 7500]],
            ],
        ],
        'Hôtellerie' => [
            'names' => ['Riad Yasmine', 'Hôtel Bab Al Bahr', 'Palais Menara', 'Hôtel Les Dunes', 'Kasbah Tizi'],
            'departments' => [
                'Réception' => [['Chef de réception', 'employe', 8000, 11000], ['Réceptionniste', 'employe', 4500, 6500]],
                'Restauration' => [['Chef de cuisine', 'cadre', 14000, 20000], ['Cuisinier(ère)', 'ouvrier', 4000, 6000], ['Serveur(se)', 'employe', 3500, 4800]],
                'Entretien' => [['Gouvernante', 'employe', 6500, 9000], ['Valet / femme de chambre', 'ouvrier', 3300, 4200]],
                'Administration' => [['Directeur d’hôtel', 'cadre', 25000, 38000], ['Comptable', 'employe', 7000, 10000]],
            ],
        ],
        'BTP' => [
            'names' => ['Bâtir Souss', 'Constructions Oum Rabia', 'Atlas Travaux', 'Chantiers du Rif', 'Béton Tensift'],
            'departments' => [
                'Chantiers' => [['Conducteur de travaux', 'cadre', 16000, 24000], ['Chef de chantier', 'employe', 8000, 12000], ['Maçon', 'ouvrier', 3600, 5000], ['Ferrailleur', 'ouvrier', 3500, 4800]],
                'Bureau d’études' => [['Ingénieur études', 'cadre', 15000, 23000], ['Dessinateur projeteur', 'employe', 7000, 10000]],
                'Administration' => [['Directeur administratif et financier', 'cadre', 22000, 32000], ['Comptable', 'employe', 7500, 11000]],
            ],
        ],
        'Textile' => [
            'names' => ['Tissages du Saïss', 'Confection Anfa', 'Atelier Zellige', 'Fils d’Agadir', 'Textiles Bouregreg'],
            'departments' => [
                'Production' => [['Chef d’atelier', 'employe', 8000, 11000], ['Couturier(ère)', 'ouvrier', 3200, 4200], ['Coupeur', 'ouvrier', 3400, 4500]],
                'Qualité' => [['Responsable qualité', 'cadre', 13000, 19000], ['Contrôleur(se) qualité', 'employe', 4500, 6500]],
                'Logistique' => [['Responsable expéditions', 'employe', 7000, 9500], ['Magasinier', 'ouvrier', 3400, 4500]],
                'Administration' => [['Directeur d’usine', 'cadre', 24000, 35000], ['Assistante RH', 'employe', 5500, 7500]],
            ],
        ],
        'Transport' => [
            'names' => ['Trans Oriental', 'Messageries Ziz', 'Route du Sud', 'Logistique Draa', 'Transports Moulouya'],
            'departments' => [
                'Exploitation' => [['Chef d’exploitation', 'cadre', 15000, 22000], ['Chauffeur poids lourd', 'ouvrier', 4500, 6500], ['Chauffeur livreur', 'ouvrier', 4000, 5200]],
                'Atelier' => [['Chef d’atelier', 'employe', 8000, 11000], ['Mécanicien', 'ouvrier', 4200, 6000]],
                'Administration' => [['Responsable administratif', 'cadre', 14000, 20000], ['Agent(e) de facturation', 'employe', 5000, 7000]],
            ],
        ],
        'Enseignement' => [
            'names' => ['École Al Fajr', 'Groupe scolaire Ibn Battuta', 'Institut Les Lauriers', 'École Annakhil', 'Collège Al Massira'],
            'departments' => [
                'Enseignement' => [['Directeur pédagogique', 'cadre', 16000, 24000], ['Enseignant(e)', 'cadre', 7000, 12000]],
                'Vie scolaire' => [['Surveillant(e) général(e)', 'employe', 6500, 9000], ['Surveillant(e)', 'employe', 3800, 5000]],
                'Administration' => [['Directeur administratif', 'cadre', 18000, 26000], ['Secrétaire', 'employe', 4500, 6500]],
            ],
        ],
        'Informatique' => [
            'names' => ['Codeo Maroc', 'Dataflow Atlas', 'Pixel Agdal', 'NetSahel', 'Cloudar Solutions'],
            'departments' => [
                'Développement' => [['Directeur technique', 'cadre', 30000, 45000], ['Développeur(se)', 'cadre', 12000, 22000], ['Testeur(se)', 'employe', 8000, 12000]],
                'Support' => [['Responsable support', 'cadre', 14000, 20000], ['Technicien(ne) support', 'employe', 6500, 9500]],
                'Commercial' => [['Responsable commercial', 'cadre', 20000, 30000], ['Chargé(e) d’affaires', 'cadre', 11000, 17000]],
                'Administration' => [['Directeur général', 'cadre', 35000, 50000], ['Office manager', 'employe', 7000, 10000]],
            ],
        ],
    ];

    private const CITIES = ['Casablanca', 'Rabat', 'Fès', 'Marrakech', 'Tanger', 'Agadir', 'Meknès', 'Oujda', 'Kénitra', 'Tétouan', 'Safi', 'El Jadida', 'Nador', 'Béni Mellal', 'Laâyoune'];

    private const MEN = ['Youssef', 'Mohamed', 'Hassan', 'Omar', 'Ayoub', 'Karim', 'Ilyas', 'Badr', 'Anouar', 'Driss', 'Tarik', 'Mounir', 'Ismail', 'Zakaria', 'Hamza', 'Mehdi', 'Rachid', 'Said', 'Abdelali', 'Brahim', 'Khalid', 'Adil', 'Yassine', 'Othmane', 'Soufiane', 'Nabil', 'Amine', 'Reda', 'Hicham', 'Jamal', 'Mustapha', 'Abdellah', 'Ali', 'Fouad', 'Walid', 'Ilias', 'Marouane', 'Achraf', 'Noureddine', 'Bilal'];

    private const WOMEN = ['Fatima', 'Khadija', 'Salma', 'Meryem', 'Hajar', 'Soukaina', 'Asmae', 'Houda', 'Loubna', 'Rim', 'Siham', 'Yasmine', 'Nawal', 'Btissam', 'Zineb', 'Imane', 'Ghita', 'Kenza', 'Leila', 'Nora', 'Sara', 'Mounia', 'Nadia', 'Sanae', 'Hanane', 'Ikram', 'Chaimae', 'Oumaima', 'Fatima Zahra', 'Hind', 'Najat', 'Amal', 'Samira', 'Wiam', 'Dounia', 'Safae', 'Kawtar', 'Aya', 'Malak', 'Rajae'];

    private const LAST = ['Alami', 'Bennis', 'Chafik', 'Doukkali', 'El Fassi', 'Filali', 'Guessous', 'Hajji', 'Iraqi', 'Jebli', 'Kabbaj', 'Laraki', 'Mernissi', 'Naji', 'Ouali', 'Rhazali', 'Sebti', 'Tahiri', 'Wahbi', 'Zniber', 'Amrani', 'Berrada', 'Cherkaoui', 'Squalli', 'Bennani', 'Idrissi', 'Tazi', 'Chraibi', 'Lahlou', 'Kettani', 'Ouazzani', 'Belkadi', 'Naciri', 'Ait Taleb', 'Ziani', 'Boukhris', 'El Ouardi', 'Harti', 'Mansouri', 'Benali', 'Rami', 'El Amrani', 'Lamrani', 'Benjelloun', 'Sabri', 'Kadiri', 'Bakkali', 'Saidi', 'Rahali', 'Moutawakil', 'Ait Ali', 'Ouchen', 'Amzil', 'Bouzid', 'Chakir', 'Lazrak', 'Zerouali', 'Haddaoui', 'El Idrissi', 'Bouchta'];

    private const BANKS = ['Attijariwafa bank', 'Banque Populaire', 'CIH Bank', 'Bank of Africa', 'BMCI', 'Crédit du Maroc', 'Société Générale Maroc', 'Al Barid Bank'];

    private const COLORS = ['#0F766E', '#7C3AED', '#B45309', '#BE123C', '#1D4E89', '#15803D', '#9D174D', '#0369A1', '#4D7C0F', '#A16207'];

    /** @var array<int, array{gender: string, job: array{0: string, 1: string|null, 2: int, 3: int}}> */
    private array $meta = [];

    public function run(): void
    {
        mt_srand(self::$seed);
        fake()->seed(self::$seed);
        $this->calculator = app(LeaveCalculator::class);
        $current = app(CurrentCompany::class);
        $today = CarbonImmutable::today();
        self::$created = [];
        [$companyId, $domain] = [DemoSeeder::$companyId, DemoSeeder::$domain];

        try {
            for ($i = 0; $i < self::$companies; $i++) {
                // The demo sub-seeders reseed the generator: each company starts from its own seed.
                mt_srand(self::$seed + $i * 101);
                $started = microtime(true);
                $company = $this->company($i, $today);
                $people = mt_rand(self::$minPeople, self::$maxPeople);

                // One transaction per company: much faster on MySQL, and all or nothing.
                DB::transaction(fn () => $current->run($company, fn () => $this->fill($company, $people, $i)));

                self::$created[] = $company->id;
                $this->command?->line(sprintf('  %2d/%d  %-34s %3d personnes  %.0f s', $i + 1, self::$companies, $company->name, $people, microtime(true) - $started));
            }
        } finally {
            [DemoSeeder::$companyId, DemoSeeder::$domain] = [$companyId, $domain];
        }

        $this->command?->line('  Factures et paiements…');
        $companies = Company::whereIn('id', self::$created)->get();
        $this->invoices($companies, $today);
        $this->payments($companies, $today);
    }

    /** The company itself: name, address, signup date, billing cycle and how it lives on the platform. */
    private function company(int $i, CarbonImmutable $today): Company
    {
        $sectorNames = array_keys(self::SECTORS);
        $sector = $sectorNames[$i % count($sectorNames)];
        $city = self::CITIES[mt_rand(0, count(self::CITIES) - 1)];
        $names = self::SECTORS[$sector]['names'];
        $name = $names[intdiv($i, count($sectorNames)) % count($names)];
        if (intdiv($i, count($sectorNames)) >= count($names)) {
            $name .= ' '.$city;
        }

        $slug = $base = Str::slug($name);
        for ($n = 2; Company::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        $signedUp = $today->subDays(mt_rand(20, 540));
        $yearly = mt_rand(1, 100) <= 30;
        $company = Company::create(['name' => $name, 'slug' => $slug, 'billing_cycle' => $yearly ? Company::YEARLY : Company::MONTHLY]);
        $company->forceFill([
            'created_at' => $signedUp->setTime(mt_rand(8, 18), mt_rand(0, 59)),
            'billing_year_starts_on' => $yearly ? $signedUp->toDateString() : null,
            'terms_accepted_at' => $signedUp,
            'setup_dismissed_at' => $signedUp->addDays(mt_rand(1, 6)),
            // A few quiet ones: the dashboard's « à risque ».
            'last_active_at' => $i % 11 === 6 ? now()->subDays(mt_rand(35, 70)) : now()->subMinutes(mt_rand(5, 2000)),
        ])->save();

        return $company;
    }

    /** Everything inside the company, run with it as the current company. */
    private function fill(Company $company, int $count, int $i): void
    {
        $sector = array_keys(self::SECTORS)[$i % count(self::SECTORS)];
        $domain = $company->slug.self::MARK;
        // The sub-seeders (attendance, reviews) read the company and its e-mail domain from DemoSeeder.
        DemoSeeder::$companyId = $company->id;
        DemoSeeder::$domain = $domain;
        $city = self::CITIES[mt_rand(0, count(self::CITIES) - 1)];

        $settings = CompanySetting::create([
            'name' => $company->name,
            'legal_form' => ['SARL', 'SARL', 'SA', 'SARL AU'][mt_rand(0, 3)],
            'address' => mt_rand(2, 240).', '.['boulevard Zerktouni', 'avenue Hassan II', 'rue Ibn Khaldoun', 'avenue des FAR', 'boulevard Mohammed VI', 'rue Allal Ben Abdellah'][mt_rand(0, 5)],
            'city' => $city,
            'phone' => '05 '.mt_rand(22, 39).' '.mt_rand(10, 99).' '.mt_rand(10, 99).' '.mt_rand(10, 99),
            'email' => 'rh@'.$domain,
            'ice' => sprintf('00%07d%06d', mt_rand(1000000, 9999999), mt_rand(100000, 999999)),
            'rc' => (string) mt_rand(10000, 699999),
            'if_number' => (string) mt_rand(10000000, 69999999),
            'cnss_number' => (string) mt_rand(1000000, 9999999),
            'brand_color' => self::COLORS[mt_rand(0, count(self::COLORS) - 1)],
            'privacy_contact' => 'dpo@'.$domain,
        ]);
        DemoSeeder::movableHolidays();

        /** @var array<string, array{model: Department, jobs: list<array{0: string, 1: ?string, 2: int, 3: int}>, manager: ?User}> $departments */
        $departments = [];
        foreach (self::SECTORS[$sector]['departments'] as $name => $jobs) {
            $departments[$name] = ['model' => Department::create(['name' => $name]), 'jobs' => $jobs, 'manager' => null];
        }

        $people = $this->people($company, $count, $departments, $domain);
        $this->hr = $people[1];
        $settings->forceFill(['signatory_name' => $this->hr->name, 'signatory_title' => 'Responsable des ressources humaines'])->save();

        foreach ($people as $person) {
            $this->profile($person);
            $this->contract($person);
            $this->document($person);
            $this->leaveHistory($person);
        }

        $this->attestations($people);
        $this->callSilent(DemoAttendanceSeeder::class);
        $this->callSilent(DemoReviewSeeder::class);

        // Who signed in lately: the platform's usage counts.
        foreach ($people as $n => $person) {
            if ($n < 3 || mt_rand(1, 100) <= 65) {
                $person->forceFill(['last_login_at' => now()->subDays(mt_rand(0, $n < 3 ? 3 : 25))->subMinutes(mt_rand(0, 600))])->save();
            }
        }
    }

    /**
     * The staff: the manager (Administrateur), HR, payroll from 40 people,
     * one manager per department, then employees spread over the departments.
     *
     * @param  array<string, array{model: Department, jobs: list<array{0: string, 1: ?string, 2: int, 3: int}>, manager: ?User}>  $departments
     * @return list<User>
     */
    private function people(Company $company, int $count, array &$departments, string $domain): array
    {
        $signedUp = Carbon::parse($company->created_at);
        $names = array_keys($departments);
        $admin = (string) end($names);
        $people = [];
        $used = [];

        for ($n = 0; $n < $count; $n++) {
            $woman = mt_rand(0, 1) === 1;
            $first = $woman ? self::WOMEN[mt_rand(0, count(self::WOMEN) - 1)] : self::MEN[mt_rand(0, count(self::MEN) - 1)];
            $last = self::LAST[mt_rand(0, count(self::LAST) - 1)];

            [$department, $job, $role, $login] = match (true) {
                $n === 0 => [$admin, $departments[$admin]['jobs'][0], Role::Admin, 'admin'],
                $n === 1 => [$admin, ['Responsable des ressources humaines', 'cadre', 16000, 26000], Role::Hr, 'rh'],
                $n === 2 && $count >= 40 => [$admin, ['Responsable paie', 'cadre', 14000, 22000], Role::Payroll, 'paie'],
                default => $this->nextPost($departments, $n),
            };
            // The first department manager and one plain employee get the easy logins.
            if ($login === null && $job === $departments[$department]['jobs'][0] && ! in_array('manager', $used, true)) {
                $login = 'manager';
            } elseif ($login === null && $n >= 8 && ! in_array('employe', $used, true)) {
                $login = 'employe';
            }
            $used[] = $login;

            // Most were there before the company signed up; some joined since.
            $hire = mt_rand(1, 100) <= 85
                ? $signedUp->copy()->subMonthsNoOverflow(mt_rand(1, 180))
                : $signedUp->copy()->addDays(mt_rand(5, max(6, (int) $signedUp->diffInDays(today()) - 5)));
            $hire = $this->nextWorkingDay($hire->min(today()));

            $user = new User;
            $user->forceFill([
                'name' => "{$first} {$last}",
                'email' => ($login ?? Str::slug("{$first}.{$last}", '.').'.'.($n + 1)).'@'.$domain,
                'password' => DemoSeeder::PASSWORD,
                'role' => $role,
                'email_verified_at' => $signedUp,
                'privacy_acknowledged_at' => $signedUp->copy()->max($hire)->addDays(mt_rand(0, 3))->min(now()),
                'matricule' => sprintf('%s-%04d', Str::upper(Str::substr(Str::slug($company->slug, ''), 0, 3)), $n + 1),
                'department_id' => $departments[$department]['model']->id,
                'job_title' => $job[0],
                'hire_date' => $hire->toDateString(),
                // In the app since the company signed up: last year's unused days carry over from then.
                'created_at' => $signedUp->copy()->max($hire),
            ])->save();

            $this->meta[$user->id] = ['gender' => $woman ? 'femme' : 'homme', 'job' => $job];
            if ($job === $departments[$department]['jobs'][0] && $departments[$department]['manager'] === null && $n > 0) {
                $departments[$department]['manager'] = $user;
            }
            $people[] = $user;
        }

        // Reporting lines: employees → their department's manager → the Administrateur.
        foreach ($people as $n => $user) {
            if ($n === 0) {
                continue;
            }
            $manager = collect($departments)->first(fn ($d) => $d['model']->id === $user->department_id)['manager'] ?? null;
            $user->forceFill(['manager_id' => $manager && ! $manager->is($user) ? $manager->id : $people[0]->id])->save();
        }

        // About 3 % left in the last months: account closed, contract ended.
        foreach (array_slice($people, 6) as $user) {
            if (mt_rand(1, 100) <= 3 && $user->email !== 'employe@'.$domain && $user->email !== 'manager@'.$domain) {
                $left = today()->subDays(mt_rand(15, 150));
                if ($left->gt(Carbon::parse($user->hire_date)->addMonths(2))) {
                    $user->forceFill(['deactivated_at' => $left])->save();
                }
            }
        }

        return $people;
    }

    /**
     * Department and job of the n-th employee: every department gets its manager
     * first, then the other jobs, the lower ones more often.
     *
     * @return array{0: string, 1: array{0: string, 1: ?string, 2: int, 3: int}, 2: Role, 3: null}
     */
    private function nextPost(array $departments, int $n): array
    {
        $names = array_keys($departments);
        foreach ($names as $name) {
            if ($departments[$name]['manager'] === null) {
                return [$name, $departments[$name]['jobs'][0], Role::User, null];
            }
        }
        // Bigger departments first (operations over administration).
        $name = $names[min(count($names) - 1, (int) floor((mt_rand(0, 99) / 100) ** 1.6 * count($names)))];
        $jobs = array_slice($departments[$name]['jobs'], 1) ?: $departments[$name]['jobs'];
        $job = $jobs[min(count($jobs) - 1, (int) floor((mt_rand(0, 99) / 100) ** 0.7 * count($jobs)))];

        return [$name, $job, Role::User, null];
    }

    private function profile(User $person): void
    {
        $first = Str::before($person->name, ' ');
        $data = [
            'gender' => $this->meta[$person->id]['gender'],
            'birth_date' => Carbon::parse($person->hire_date)->subYears(mt_rand(20, 40))->subDays(mt_rand(0, 360))->min(now()->subYears(19))->toDateString(),
            'birth_place' => self::CITIES[mt_rand(0, count(self::CITIES) - 1)],
            'city' => self::CITIES[mt_rand(0, count(self::CITIES) - 1)],
            'address' => mt_rand(1, 300).', '.['rue', 'avenue', 'boulevard', 'impasse'][mt_rand(0, 3)].' '.['des Orangers', 'Ibn Sina', 'Al Massira', 'Oued Sebou', 'des Roses', 'Moulay Youssef', 'Al Qods'][mt_rand(0, 6)],
            'personal_email' => Str::slug($person->name, '.').'.'.$person->id.'@perso'.self::MARK,
            'bank_name' => self::BANKS[mt_rand(0, count(self::BANKS) - 1)],
            'emergency_contact_name' => (mt_rand(0, 1) ? self::WOMEN[mt_rand(0, count(self::WOMEN) - 1)] : self::MEN[mt_rand(0, count(self::MEN) - 1)]).' '.Str::after($person->name, $first.' '),
            'updated_by' => $this->hr->id,
        ];
        // A few files are left incomplete, as in real life.
        if (mt_rand(1, 100) <= 6) {
            $data += ['rib' => null, 'cnss_number' => null];
        }

        EmployeeProfile::factory()->for($person)->create($data);
    }

    private function contract(User $person): void
    {
        [$title, $category, $min, $max] = $this->meta[$person->id]['job'];
        $hire = Carbon::parse($person->hire_date);
        $salary = (string) (round(mt_rand($min, $max) / 50) * 50);
        $base = ['category' => $category, 'job_title' => $title, 'gross_salary' => $salary, 'created_by' => $this->hr->id, 'start_date' => $hire->toDateString()];
        $roll = mt_rand(1, 100);
        $recent = $hire->gt(now()->subMonths(3));
        $trial = $recent ? $hire->copy()->addMonths($category === 'cadre' ? 3 : 1)->subDay()->toDateString() : null;
        $end = $person->deactivated_at ? Carbon::parse($person->deactivated_at)->subDay()->toDateString() : null;

        $person->contracts()->create(match (true) {
            $roll <= 12 && $person->role === Role::User => [...$base, 'type' => 'cdd', 'end_date' => $end ?? now()->addDays(mt_rand(10, 330))->toDateString(), 'trial_end' => $recent ? $hire->copy()->addDays(13)->toDateString() : null],
            $roll <= 17 && $person->role === Role::User => [...$base, 'type' => 'anapec', 'end_date' => $end ?? $hire->copy()->addMonths(24)->subDay()->max(now()->addDays(20))->toDateString()],
            $roll <= 20 && $person->role === Role::User => [...$base, 'type' => 'stage', 'category' => null, 'gross_salary' => '3000', 'end_date' => $end ?? now()->addDays(mt_rand(10, 150))->toDateString()],
            default => [...$base, 'type' => 'cdi', 'end_date' => $end, 'trial_end' => $trial],
        });
    }

    /** The CIN copy, with its expiry date: some to renew soon, a few expired. */
    private function document(User $person): void
    {
        $roll = mt_rand(1, 100);
        $expires = match (true) {
            $roll <= 3 => now()->subDays(mt_rand(1, 40)),
            $roll <= 8 => now()->addDays(mt_rand(5, 30)),
            default => now()->addYears(mt_rand(1, 9))->addDays(mt_rand(0, 300)),
        };
        $path = app(CurrentCompany::class)->storagePath("employee-documents/{$person->id}/").Str::uuid().'.pdf';
        $content = DemoSeeder::pdf("Copie CIN - {$person->name}");
        Storage::disk(EmployeeDocument::DISK)->put($path, $content);

        EmployeeDocument::create([
            'user_id' => $person->id, 'uploaded_by' => $this->hr->id, 'category' => 'cin', 'expires_on' => $expires->toDateString(),
            'original_name' => 'copie-cin.pdf', 'path' => $path, 'mime_type' => 'application/pdf', 'size' => strlen($content),
        ]);
    }

    /**
     * Attestations: a few issued, some waiting for HR.
     *
     * @param  list<User>  $people
     */
    private function attestations(array $people): void
    {
        $issuer = app(AttestationIssuer::class);
        $active = array_values(array_filter($people, fn (User $u) => $u->isActive() && $u->role === Role::User));

        foreach (array_slice($active, 3, max(2, intdiv(count($active), 12))) as $n => $person) {
            $attestation = $person->attestations()->make([
                'type' => $n % 3 === 0 ? AttestationType::Salary : AttestationType::Work,
                'purpose' => ['Demande de visa', 'Dossier de crédit', 'Location d’appartement', null][mt_rand(0, 3)],
                'status' => AttestationStatus::Requested,
                'requested_by' => $person->id,
            ]);
            // Waiting for HR, or issued (when everything it needs is on file).
            if ($n % 4 === 3 || $issuer->missing($person, $attestation->type) !== []) {
                $attestation->save();
            } else {
                $issuer->issue($attestation, $this->hr);
                $attestation->forceFill(['created_at' => now()->subDays(mt_rand(3, 120))])->save();
            }
        }
    }

    /**
     * Invoices as the daily command would have made them since each company
     * signed up (every 1st of the month, and the anniversary for yearly ones).
     *
     * @param  \Illuminate\Support\Collection<int, Company>  $companies
     */
    private function invoices($companies, CarbonImmutable $today): void
    {
        $generator = app(InvoiceGenerator::class);
        $current = app(CurrentCompany::class);

        foreach ($companies as $company) {
            $start = $company->created_at->toImmutable()->startOfDay();
            $days = [];
            for ($day = $start->startOfMonth()->addMonth(); $day->lessThanOrEqualTo($today); $day = $day->addMonth()) {
                $days[] = $day->toDateString();
            }
            if ($company->billing_cycle === Company::YEARLY) {
                for ($day = $start; $day->lessThanOrEqualTo($today); $day = $day->addMonthNoOverflow()) {
                    $days[] = $day->toDateString();
                }
            }
            sort($days);
            foreach (array_unique($days) as $day) {
                $current->run($company, fn () => $generator->run($company, CarbonImmutable::parse($day)));
            }
        }
    }

    /**
     * Paid a few days after issue, the latest ones often not yet. Every 9th
     * company hasn't paid for two months (read-only space, 8.35), and every
     * 17th was suspended by the platform.
     *
     * @param  \Illuminate\Support\Collection<int, Company>  $companies
     */
    private function payments($companies, CarbonImmutable $today): void
    {
        $methods = ['virement', 'virement', 'virement', 'cheque', 'carte'];

        foreach ($companies->values() as $n => $company) {
            $late = $n % 9 === 4;
            foreach (Invoice::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->get() as $invoice) {
                $unpaid = $late
                    ? $invoice->issued_on->greaterThanOrEqualTo($today->startOfMonth()->subMonthsNoOverflow(2))
                    : $invoice->due_on->greaterThanOrEqualTo($today) && mt_rand(1, 100) <= 70;
                if ($unpaid) {
                    continue;
                }
                $method = $methods[mt_rand(0, count($methods) - 1)];
                $invoice->markPaid(
                    $invoice->issued_on->toImmutable()->addDays(mt_rand(2, 14))->min($today)->toDateString(),
                    $method,
                    $method === 'carte' ? null : Str::upper(Str::substr($method, 0, 3)).'-'.mt_rand(100000, 999999),
                    'Équipe plateforme',
                );
            }

            if ($n % 17 === 9) {
                $company->forceFill(['status' => Company::SUSPENDED, 'suspended_at' => now()->subDays(mt_rand(3, 30))])->save();
            }
        }
    }
}
