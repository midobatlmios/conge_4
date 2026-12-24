<?php

use App\Enums\Role;
use App\Models\CompanySetting;
use App\Models\EmploymentContract;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\PayslipCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

/* 7.4: the yearly tax return on salaries, its files, and the employee's summary. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-01-20 10:00:00');
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Sara El Alami', 'matricule' => 'M7', 'hire_date' => '2026-01-01']);
    $this->employee->profile()->create(['cin' => 'BK123456', 'cnss_number' => '111111111', 'marital_status' => 'marie', 'children_count' => 1, 'address' => '3, rue Atlas & fils', 'city' => 'Fès']);
    EmploymentContract::create(['user_id' => $this->employee->id, 'type' => 'cdi', 'category' => 'cadre', 'gross_salary' => '10000', 'start_date' => '2026-01-01']);
    CompanySetting::updateOrCreate([], ['name' => 'Atlas', 'address' => '1, bd Zerktouni', 'city' => 'Casablanca', 'if_number' => '40111222', 'signatory_name' => 'X']);
});

/** A month of payroll with one payslip per person, as the payroll page makes it. */
function taxMonth(string $month, string $status, array $people, array $extra = []): PayrollRun
{
    $calculator = app(PayslipCalculator::class);
    $day = Carbon::parse("{$month}-01");
    $run = PayrollRun::create(['month' => $day, 'status' => $status]);
    foreach ($people as $person) {
        $person = User::with(['contracts', 'careerChanges', 'profile'])->find($person->id);
        $inputs = [...$calculator->inputs($person, $day), ...$extra];
        $run->payslips()->create(['user_id' => $person->id, 'inputs' => $inputs, 'figures' => [...$calculator->compute($inputs, $day), 'employee' => $calculator->employee($person)]]);
    }

    return $run;
}

const TAX_CODES = ['commune_code' => '111.01.01', 'business_tax_id' => '777', 'payment_method' => 'SIR', 'rate_codes' => ['25' => 'TPP.25.TEST'], 'payments' => ['01' => ['paid_on' => '2026-02-20', 'reference' => 'R1', 'receipt' => 'Q1']]];

test('the year adds up the payslips of validated months only', function () {
    taxMonth('2026-01', 'locked', [$this->employee], ['bonuses' => [['label' => 'Transport', 'amount' => 500, 'taxable' => false]]]);
    taxMonth('2026-02', 'locked', [$this->employee], ['reimbursements' => [['label' => 'Frais', 'amount' => 300]]]);
    taxMonth('2026-03', 'draft', [$this->employee]);
    $f = Payslip::oldest('id')->first()->figures;

    $this->actingAs($this->paie)->get('/admin/declaration-ir')->assertInertia(fn (Assert $page) => $page
        ->component('Admin/TaxReturn')
        ->where('year', 2026) // in January, last year's return
        ->where('deadline', '2027-03-01')
        ->has('lines', 1)
        ->where('lines.0.first_name', 'Sara')->where('lines.0.last_name', 'El Alami')
        ->where('lines.0.months', 2)
        ->where('lines.0.gross', 20000)
        // The transport allowance is exempt; expenses paid back are not income.
        ->where('lines.0.exempt', 500)->where('lines.0.paid', 20500)
        ->where('lines.0.taxable', round($f['taxable'] * 2, 2))
        ->where('lines.0.ir', round($f['ir'] * 2, 2))
        ->where('withheld.01', $f['ir'])->where('withheld.03', 0)
        ->where('gaps.months', ['2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'])
        ->where('gaps.people', [])
        ->where('missingForXml', ['code commune', 'code du taux de frais professionnels 25 %']));

    $sheet = IOFactory::load($this->get('/admin/declaration-ir/2026/excel')->assertOk()->getFile()->getPathname())->getSheet(0)->toArray(formatData: false);
    expect(array_combine($sheet[3], $sheet[4]))->toMatchArray(['Nom' => 'El Alami', 'CIN' => 'BK123456', 'Brut versé' => 20500, 'IR retenu' => round($f['ir'] * 2, 2)]);
});

test('a company with no validated month yet sees an empty return', function () {
    $empty = fn (Assert $page) => $page
        ->component('Admin/TaxReturn')
        ->where('year', 2026)
        ->where('years', [2026])
        ->where('lines', [])
        ->where('rates', [])
        ->has('gaps.months', 12)
        ->where('missingForXml.0', 'une paie validée');

    $this->actingAs($this->paie)->get('/admin/declaration-ir')->assertOk()->assertInertia($empty);

    // The same while its first month is still being prepared.
    taxMonth('2026-12', 'draft', [$this->employee]);
    $this->get('/admin/declaration-ir')->assertOk()->assertInertia($empty);

    // Nothing to file, but no error either.
    $this->get('/admin/declaration-ir/2026/xml')->assertRedirect('/admin/declaration-ir?year=2026')->assertSessionHas('error');
    $this->get('/admin/declaration-ir/2026/excel')->assertOk();
});

test('the XML file needs its codes, then follows the specification\'s order', function () {
    taxMonth('2026-01', 'locked', [$this->employee]);
    taxMonth('2026-02', 'locked', [$this->employee]);
    $f = Payslip::oldest('id')->first()->figures;

    $this->actingAs($this->paie)->get('/admin/declaration-ir/2026/xml')->assertRedirect('/admin/declaration-ir?year=2026')->assertSessionHas('error');
    $this->put('/admin/declaration-ir/2026', [...TAX_CODES, 'payment_method' => 'X', 'payments' => ['13' => []]])->assertSessionHasErrors(['payment_method', 'payments']);
    $this->put('/admin/declaration-ir/2026', TAX_CODES)->assertSessionHasNoErrors();

    $content = $this->get('/admin/declaration-ir/2026/xml')->assertOk()->assertDownload('etat-9421_40111222_2026.xml')->getContent();
    $xml = simplexml_load_string($content);
    $person = $xml->listPersonnelPermanent->PersonnelPermanent;

    expect((string) $xml->identifiantFiscal)->toBe('40111222')
        ->and((string) $xml->commune->code)->toBe('111.01.01')
        ->and((string) $xml->effectifTotal)->toBe('1')
        ->and((string) $xml->totalMtIrPrelevePP)->toBe(number_format($f['ir'] * 2, 2, '.', ''))
        ->and(array_keys((array) $person))->toBe(['nom', 'prenom', 'adressePersonnelle', 'numCNI', 'numCE', 'numPPR', 'numCNSS', 'ifu', 'mtBrutTraitementSalaire', 'periode', 'mtExonere', 'mtEcheances', 'nbrReductions', 'mtIndemnite', 'mtAvantages', 'mtRevenuBrutImposable', 'mtFraisProfess', 'mtCotisationAssur', 'mtAutresRetenues', 'mtRevenuNetImposable', 'mtTotalDeduction', 'irPreleve', 'casSportif', 'numMatricule', 'datePermis', 'dateAutorisation', 'refSituationFamiliale', 'refTaux'])
        // Special characters are escaped, accents kept.
        ->and((string) $person->adressePersonnelle)->toBe('3, rue Atlas & fils, Fès')
        ->and((string) $person->numCNI)->toBe('BK123456')
        ->and((string) $person->periode)->toBe('59')
        ->and((string) $person->nbrReductions)->toBe('2')
        ->and((string) $person->refSituationFamiliale->code)->toBe('M')
        ->and((string) $person->refTaux->code)->toBe('TPP.25.TEST')
        // Only January has a payment date.
        ->and($xml->listVersements->VersementTraitementSalaire)->toHaveCount(1)
        ->and((string) $xml->listVersements->VersementTraitementSalaire->listDetailPaiement->DetailPaiementTraitementSalaire->numQuittance)->toBe('Q1');

    // Next year starts with the same codes, not with the same payments.
    expect(TaxReturn::forYear(2027))->commune_code->toBe('111.01.01')->payments->toBeNull();
});

test('months under an internship go to the trainees\' list', function () {
    $trainee = User::factory()->create(['role' => Role::User, 'name' => 'Ali Tazi', 'hire_date' => '2026-01-01']);
    EmploymentContract::create(['user_id' => $trainee->id, 'type' => 'stage', 'category' => 'employe', 'gross_salary' => '4000', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31']);
    EmploymentContract::create(['user_id' => $trainee->id, 'type' => 'cdi', 'category' => 'employe', 'gross_salary' => '7000', 'start_date' => '2026-02-01']);
    taxMonth('2026-01', 'locked', [$trainee]);
    taxMonth('2026-02', 'locked', [$trainee]);

    $this->actingAs($this->paie)->get('/admin/declaration-ir?year=2026')->assertInertia(fn (Assert $page) => $page
        ->has('lines', 2)
        ->where('lines', fn ($lines) => collect($lines)->pluck('gross', 'trainee')->sortKeys()->values()->all() == [7000, 4000])
        // Listed once, though on two lines.
        ->has('gaps.people', 1)->where('gaps.people.0.missing', ['CIN', 'N° CNSS', 'adresse', 'situation familiale']));
});

test('employees download their own summary once the year is over and all validated', function () {
    taxMonth('2026-11', 'locked', [$this->employee]);
    $december = taxMonth('2026-12', 'ready', [$this->employee]);
    $this->actingAs($this->employee)->get('/admin/declaration-ir')->assertForbidden();
    $this->get('/admin/declaration-ir/2026/xml')->assertForbidden();
    $this->get("/admin/declaration-ir/2026/employes/{$this->employee->id}/pdf")->assertForbidden();

    // December is still open.
    $this->get('/recapitulatif-annuel/2026/pdf')->assertNotFound();
    $december->update(['status' => 'locked']);
    $this->get('/settings/payslips')->assertInertia(fn (Assert $page) => $page->where('years', [2026]));
    $this->get('/recapitulatif-annuel/2026/pdf')->assertOk()->assertDownload('recapitulatif-2026-sara-el-alami.pdf');
    $this->get('/recapitulatif-annuel/2025/pdf')->assertNotFound();

    // Someone never paid has none; Paie's download is logged.
    $this->actingAs($this->paie)->get('/recapitulatif-annuel/2026/pdf')->assertNotFound();
    $this->get("/admin/declaration-ir/2026/employes/{$this->employee->id}/pdf")->assertOk();
    $this->assertDatabaseHas('personal_data_accesses', ['subject_id' => $this->employee->id, 'action' => 'income_summary']);
});
