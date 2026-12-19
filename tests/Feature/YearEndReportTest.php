<?php

use App\Enums\Role;
use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Department;
use App\Models\EmploymentContract;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\Analytics\YearEndExtras;
use App\Services\Analytics\YearEndTables;
use App\Services\HrIndicators;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

uses(RefreshDatabase::class);

const YEAR_END_BASE_SHEETS = ['Synthèse', 'Mensuel', 'Départements', 'Soldes de congés'];
const YEAR_END_NEW_SHEETS = ['Masse salariale N-1', 'Prévision des soldes', 'Couverture', 'Prévision des absences', 'Recrutement', 'Écart des salaires'];

beforeEach(function () {
    $this->travelTo('2026-10-14 10:00');
    $this->hr = User::factory()->create(['role' => Role::Hr]);
    $this->logistics = Department::create(['name' => 'Logistique']);

    // Five warehouse staff (one hired in June: days left at year end), one of them away next week.
    foreach ([5000, 5500, 6000, 6500, 7000] as $i => $salary) {
        $user = User::factory()->create(['role' => Role::User, 'job_title' => 'Magasinier', 'department_id' => $this->logistics->id, 'hire_date' => $i === 0 ? '2026-06-01' : '2020-01-01']);
        EmploymentContract::create(['user_id' => $user->id, 'type' => 'cdi', 'category' => 'ouvrier', 'gross_salary' => (string) $salary, 'start_date' => $user->hire_date]);
    }
    Demande::create(['user_id' => $user->id, 'type_conge' => 'annuel', 'date_debut' => '2026-10-19', 'date_fin' => '2026-10-21', 'date_demande' => '2026-10-01', 'etat' => 'acceptée']);

    $offer = JobOffer::create(['title' => 'Cariste', 'contract_type' => 'cdi', 'description' => 'x', 'status' => 'published', 'published_at' => now()->subWeeks(3)]);
    foreach (['new', 'screening', 'interview', 'rejected'] as $i => $stage) {
        $offer->candidates()->create(['name' => "Candidat {$i}", 'email' => "c{$i}@example.test", 'stage' => $stage]);
    }
});

function workbook(string $url): Spreadsheet
{
    return IOFactory::load(test()->get($url)->assertOk()->getFile()->getPathname());
}

/** The sheet as rows keyed by its headings (row 4). */
function sheetRows(Spreadsheet $book, string $name): array
{
    $rows = $book->getSheetByName($name)->toArray(null, true, false);
    $headings = $rows[3];

    return array_map(fn (array $row) => array_combine($headings, $row), array_slice($rows, 4));
}

test('the current year\'s report adds the §10 sheets, with the same numbers as their pages', function () {
    $this->actingAs($this->hr);
    $book = workbook('/admin/indicators/export');
    expect($book->getSheetNames())->toBe([...YEAR_END_BASE_SHEETS, ...YEAR_END_NEW_SHEETS]);

    $pay = $this->get('/admin/recrutement-remuneration')->inertiaPage()['props'];
    $coverage = $this->get('/admin/couverture')->inertiaPage()['props']['coverage'];
    $forecast = $this->get('/admin/indicators')->inertiaPage()['props']['forecast'];

    // Payroll year on year: the total row.
    $payroll = collect(sheetRows($book, 'Masse salariale N-1'))->firstWhere('Département', 'Total');
    expect($payroll['Masse 2026 (DH)'])->toEqual($pay['payroll']['total']['current'])
        ->and($payroll['Masse 2025 (DH)'])->toEqual($pay['payroll']['total']['previous']);

    // Funnel: « Actuellement » = the board's columns, « Atteint » = the page's.
    $funnel = collect(sheetRows($book, 'Recrutement'))->where('Offre', 'Toutes les offres')->keyBy('Étape');
    expect($funnel['Refusé']['Actuellement'])->toEqual($pay['funnel']['total']['current']['rejected'])
        ->and($funnel['Présélection']['Atteint'])->toEqual($pay['funnel']['total']['reached']['screening'])
        ->and($funnel['Entretien']['Conversion (%)'])->toEqual($pay['funnel']['total']['steps'][1]['conversion']);

    // Pay spread and coverage.
    $spread = sheetRows($book, 'Écart des salaires')[0];
    expect($spread)->toMatchArray(['Groupe' => 'Magasinier', 'Médiane (DH)' => $pay['spread']['titles'][0]['median'], '1er quartile (DH)' => $pay['spread']['titles'][0]['q1']]);
    $logistics = collect(sheetRows($book, 'Couverture'))->firstWhere('Département', 'Logistique');
    expect($logistics['Pic d’absence (%)'])->toEqual(collect($coverage['groups'])->firstWhere('name', 'Logistique')['peak'])
        ->and($logistics['Jour du pic'])->toBe('19/10/2026');

    // Balance forecast: the « Indicateurs RH » list.
    expect(collect(sheetRows($book, 'Prévision des soldes'))->pluck('Restants prévus (j)')->all())
        ->toEqual(collect($forecast)->pluck('left')->all())
        ->not->toBeEmpty();
});

test('a past year only adds the payroll comparison; a department report only its forecast', function () {
    $this->actingAs($this->hr);

    expect(workbook('/admin/indicators/export?year=2025')->getSheetNames())->toBe([...YEAR_END_BASE_SHEETS, 'Masse salariale N-1']);
    expect(workbook("/admin/indicators/export?department={$this->logistics->id}")->getSheetNames())->toBe([...YEAR_END_BASE_SHEETS, 'Prévision des soldes']);
});

test('Paie\'s report leaves out the Admin and RH pages\' figures', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Payroll]));

    expect(workbook('/admin/indicators/export')->getSheetNames())->toBe([...YEAR_END_BASE_SHEETS, 'Masse salariale N-1', 'Prévision des soldes']);
});

test('the PDF has the same sections as the workbook', function () {
    $this->actingAs($this->hr);
    $this->get('/admin/indicators/export-pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

    $sections = app(YearEndTables::class)->tables(app(YearEndExtras::class)->compute(2026, null, null, $this->hr));
    $html = view('pdf.indicators', [
        'd' => app(HrIndicators::class)->compute(2026), 'department' => null, 'company' => CompanySetting::current(), 'logo' => null, 'sections' => $sections,
    ])->render();

    expect($sections)->toHaveCount(6);
    foreach ($sections as $section) {
        expect($html)->toContain(e($section['title']));
    }
    expect($html)->toContain('Toutes les offres')->toContain('Magasinier');
});
