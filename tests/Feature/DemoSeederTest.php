<?php

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Attestation;
use App\Models\Company;
use App\Models\Demande;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Services\CompanyData;
use App\Services\LeaveCalculator;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('uploads');
    $this->seed(DemoSeeder::class);
});

test('the demo company has staff, managers, contracts, folders and a year of leave', function () {
    expect(User::count())->toBe(27)
        ->and(User::whereNotNull('deactivated_at')->count())->toBe(1)
        ->and(User::where('email', 'admin@'.DemoSeeder::DOMAIN)->sole()->isAdmin())->toBeTrue()
        ->and(User::where('email', 'employe@'.DemoSeeder::DOMAIN)->sole()->manager->email)->toBe('manager@'.DemoSeeder::DOMAIN)
        ->and(Demande::count())->toBeGreaterThan(80)
        ->and(Demande::where('type_conge', LeaveType::Sick)->count())->toBeGreaterThan(5)
        ->and(EmployeeDocument::count())->toBeGreaterThan(50)
        ->and(Attestation::count())->toBe(6)
        ->and(App\Models\CareerChange::count())->toBe(6)
        // A month and more of clocking, with corrections waiting for the sales manager.
        ->and(App\Models\AttendanceRecord::count())->toBeGreaterThan(400)
        ->and(App\Models\AttendanceCorrection::pending()->count())->toBe(2)
        // Last year closed, this year in progress with two recommendations for HR.
        ->and(App\Models\ReviewCampaign::count())->toBe(2)
        ->and(App\Models\Review::where('recommendation_status', 'pending')->count())->toBe(2)
        // Three offers on the careers page, candidates at every stage.
        ->and(App\Models\JobOffer::open()->count())->toBe(3)
        ->and(App\Models\Candidate::distinct()->count('stage'))->toBe(6)
        // This year's training plan, last year's payroll validated, expense reports at four steps.
        ->and(App\Models\Training::count())->toBe(3)
        // Only the warehouse drives forklifts (the skills matrix is on the public home page).
        ->and(App\Models\EmployeeSkill::whereRelation('skill', 'name', 'Conduite de chariot élévateur')->get()->map->user->pluck('department.name')->unique()->all())->toBe(['Logistique'])
        ->and(App\Models\PayrollRun::where('status', 'locked')->count())->toBe(12)
        ->and(App\Models\ExpenseReport::distinct()->count('status'))->toBe(4);

    // Sara was promoted: her salary before the promotion is still known (payroll cost).
    $sara = User::with(['contracts', 'careerChanges'])->where('email', 'employe@'.DemoSeeder::DOMAIN)->sole();
    expect($sara->salaryOn(now()->subYear()))->toBe(10000.0)
        ->and($sara->salaryOn(today()))->toBe(12500.0);

    User::all()->each(fn (User $user) => expect($user->contracts()->exists())->toBeTrue()
        ->and($user->profile)->not->toBeNull());
});

test('demo leave follows the app rules: no overlap, annual leave within what is earned', function () {
    $calculator = app(LeaveCalculator::class);

    foreach (User::all() as $user) {
        $active = $user->demandes()->whereNotIn('etat', LeaveStatus::inactive())->orderBy('date_debut')->get();

        $active->each(function (Demande $leave) use ($user) {
            expect(Demande::overlapping($user->id, $leave->date_debut, $leave->date_fin, $leave->id)->exists())
                ->toBeFalse("{$user->name}: overlapping leave on {$leave->date_debut}");
        });

        if ($user->isActive()) {
            expect($calculator->balance($user)['remainingDays'] ?? 0)->toBeGreaterThanOrEqual(0);
        }
    }
});

test('the warehouse works in two shifts, each clocked at their own hours', function () {
    $teams = App\Models\WorkTeam::with('members')->orderBy('name')->get();
    expect($teams->pluck('name')->all())->toBe(['Équipe A', 'Équipe B'])
        ->and($teams->map(fn ($team) => $team->members->count())->all())->toBe([2, 2])
        // The demo shows an example that needs no reminder of the Labour Code.
        ->and(app(App\Services\WorkingTimeChecks::class)->of(App\Models\WorkCycle::sole()))->toBe([])
        ->and(App\Models\ShiftChange::where('extra', true)->count())->toBeLessThanOrEqual(1)
        ->and(App\Models\ShiftChange::count())->toBeGreaterThan(0);

    $arrivals = App\Models\AttendanceRecord::whereIn('user_id', $teams->flatMap->members->pluck('user_id'))->pluck('clock_in');
    expect($arrivals->filter(fn (string $time) => $time < '07:00')->count())->toBeGreaterThan(10)
        ->and($arrivals->filter(fn (string $time) => $time > '13:30')->count())->toBeGreaterThan(10);
});

test('the showcase cases are there for HR', function () {
    $rh = User::where('email', 'rh@'.DemoSeeder::DOMAIN)->sole();

    $this->actingAs($rh)->get('/admin/overview')->assertInertia(fn ($page) => $page
        ->where('cnssPending', fn ($rows) => count($rows) >= 1)
        ->where('contractAlerts', fn ($rows) => count($rows) >= 2)
        ->where('expiringDocuments', fn ($rows) => count($rows) >= 3)
        ->where('counts.pending', fn ($n) => $n >= 2)
        ->where('counts.cancellations', 1)
        // HR administration (7.5 to 7.7): each kind of deadline is shown.
        ->where('administration', fn ($rows) => collect($rows)->pluck('group')->unique()->sort()->values()->all()
            === ['Accidents du travail', 'Matériel non rendu', 'Procédures disciplinaires', 'Visites médicales']));

    $this->actingAs($rh)->get('/admin/attestations')->assertInertia(fn ($page) => $page->has('attestations', 6));
});

test('the export of a whole company leaves nothing encrypted', function () {
    // Every table with an encrypted column, as the demo fills them.
    $scrambled = fn (string $text) => str_contains($text, 'eyJpdiI6');
    $stored = collect(['attestations', 'benefit_memberships', 'career_changes', 'disciplinary_cases', 'employee_profiles', 'employment_contracts', 'loan_payments', 'loans', 'medical_visits', 'payslips', 'reviews', 'work_accidents'])
        ->reject(fn (string $table) => $scrambled(json_encode(DB::table($table)->get())));
    expect($stored->all())->toBe([]);

    $path = app(CompanyData::class)->export(Company::findOrFail(Company::FIRST));
    $zip = new ZipArchive;
    $zip->open($path);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        expect($scrambled($zip->getFromIndex($i)))->toBeFalse($zip->getNameIndex($i));
    }
    $zip->close();
    unlink($path);
});

test('demo:reset refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:reset', ['--force' => true])->assertFailed();
    expect(User::count())->toBe(27);
});
