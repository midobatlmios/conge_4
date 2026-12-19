<?php

use App\Models\Demande;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\Site;
use App\Models\User;
use App\Services\LeaveCalculator;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 8.20: reports, exports, the org chart, calendars, iCal feeds and imports stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

/** An accepted leave in June 2026 and a department, in the current company. */
function reportData(User $employee, string $department): void
{
    $employee->forceFill(['department_id' => Department::create(['name' => $department])->id, 'hire_date' => '2020-01-01'])->save();
    Demande::create([
        'user_id' => $employee->id, 'type_conge' => 'annuel', 'date_debut' => '2026-06-15', 'date_fin' => '2026-06-16',
        'date_demande' => '2026-06-01', 'etat' => 'acceptée',
    ]);
}

beforeEach(function () {
    Storage::fake('uploads');
    $this->travelTo('2026-06-15 10:00');
    $current = app(CurrentCompany::class);
    $current->run($this->a->company, function () {
        $this->a->employee->forceFill(['name' => 'Karim Atlas', 'manager_id' => $this->a->hr->id])->save();
        reportData($this->a->employee, 'Logistique Atlas');
    });
    $current->run($this->b->company, function () {
        $this->b->employee->forceFill(['name' => 'Salma Bennani', 'manager_id' => $this->b->hr->id])->save();
        reportData($this->b->employee, 'Atelier Bennani');
    });
});

test('company B\'s reports, exports, org chart and calendars show none of company A\'s people', function () {
    $pages = ['/admin/overview', '/admin/indicators?year=2026', '/admin/indicators/export?year=2026', '/admin/payroll?month=2026-06',
        '/admin/payroll/export?month=2026-06', '/organigramme', '/calendrier?month=2026-06', '/dashboard', '/equipe', '/admin/users'];

    $this->actingAs($this->a->hr);
    foreach (['/admin/overview', '/admin/payroll?month=2026-06', '/calendrier?month=2026-06'] as $url) {
        $this->assertStringContainsString('Karim Atlas', json_encode($this->get($url)->inertiaPage()['props'], JSON_UNESCAPED_UNICODE), $url);
    }

    $this->actingAs($this->b->hr);
    foreach ($pages as $url) {
        $this->assertCannotSee($this->get($url), 'Karim Atlas', 'Logistique Atlas');
    }
    $this->get('/admin/indicators/export-pdf?year=2026')->assertOk();
});

test('an iCal team feed lists only its owner\'s company', function () {
    $feed = function (User $manager) {
        $this->actingAs($manager)->post('/settings/calendar')->assertSessionHasNoErrors();
        $token = $manager->fresh()->calendar_token;
        auth()->logout();

        return $this->get("/calendrier/abonnement/{$token}/team.ics")->assertOk()->getContent();
    };

    expect($feed($this->a->hr))->toContain('Karim Atlas')->not->toContain('Salma Bennani')
        ->and($feed($this->b->hr))->toContain('Salma Bennani')->not->toContain('Karim Atlas');
});

test('an import file only works inside the company that uploaded it', function () {
    $file = UploadedFile::fake()->createWithContent('employes.csv', "Nom complet,E-mail professionnel,Date d'embauche\nNouveau,nouveau@atlas.test,08/01/2024\n");
    $redirect = $this->actingAs($this->a->hr)->post('/admin/import', ['file' => $file])->assertRedirect()->headers->get('Location');
    parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
    $token = $query['fichier'];

    $this->get("/admin/import/{$token}/erreurs")->assertOk();
    $this->assertNotFoundFor($this->b->hr, "/admin/import/{$token}/erreurs");
    $this->actingAs($this->b->hr)->post("/admin/import/{$token}/confirm")->assertNotFound();
    expect(User::withoutGlobalScopes()->where('email', 'nouveau@atlas.test')->exists())->toBeFalse();
});

test('each company\'s local holidays count for its own people, company after company in one process', function () {
    $current = app(CurrentCompany::class);
    // B has a site with a local holiday on Wednesday 17 June; A has none.
    $current->run($this->b->company, function () {
        $site = Site::create(['name' => 'Fès']);
        $this->b->employee->forceFill(['site_id' => $site->id])->save();
        Holiday::create(['name' => 'Moussem local', 'date' => '2026-06-17', 'recurring' => false, 'site_id' => $site->id]);
    });
    LeaveCalculator::flushUserSites(); // as the app does after a site change
    $days = fn (User $user) => app(LeaveCalculator::class)->forUser($user->id)->workingDays('2026-06-15', '2026-06-19');

    // A first (fills the user → site cache for A), then B: B's site must still be found.
    expect($current->run($this->a->company, fn () => $days($this->a->employee)))->toBe(5)
        ->and($current->run($this->b->company, fn () => $days($this->b->employee)))->toBe(4);
});

test('the monthly series behind the HR indicator charts count only the company\'s own people', function () {
    app(CurrentCompany::class)->run($this->a->company, fn () => User::factory()->forCompany($this->a->company)->count(4)->create(['hire_date' => '2026-03-10']));
    $months = fn (User $hr) => collect($this->actingAs($hr)->get('/admin/indicators?year=2026')->assertOk()->inertiaPage()['props']['months']);

    $a = $months($this->a->hr);
    $b = $months($this->b->hr);

    expect($a[2]['hires'])->toBe(4)                 // March: A's four hires
        ->and($a[5]['headcount'])->toBe(7)          // June: A's 3 accounts + 4
        ->and($b[2]['hires'])->toBe(0)
        ->and($b[5]['headcount'])->toBe(3)
        ->and($b->sum('hires'))->toBe($a->sum('hires') - 4);
});

test('the §10 sheets of company B\'s year-end report show none of company A\'s offers or people', function () {
    app(CurrentCompany::class)->run($this->a->company, function () {
        $offer = App\Models\JobOffer::create(['title' => 'Offre Atlas', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()]);
        $offer->candidates()->create(['name' => 'Candidat Atlas', 'email' => 'atlas@example.test', 'stage' => 'interview']);
        User::factory()->create(['name' => 'Karim Atlas', 'hire_date' => now()->startOfYear()->addMonths(5)]);
    });
    $sheets = function (User $hr) {
        $book = PhpOffice\PhpSpreadsheet\IOFactory::load($this->actingAs($hr)->get('/admin/indicators/export')->assertOk()->getFile()->getPathname());

        return collect(['Recrutement', 'Prévision des soldes'])
            ->map(fn (string $name) => json_encode($book->getSheetByName($name)->toArray(), JSON_UNESCAPED_UNICODE))->implode(' ');
    };

    expect($sheets($this->a->hr))->toContain('Offre Atlas')->toContain('Karim Atlas');
    expect($sheets($this->b->hr))->not->toContain('Offre Atlas')->not->toContain('Karim Atlas');
});
