<?php

use App\Enums\LeaveType;
use App\Enums\Role;
use App\Models\Demande;
use App\Models\User;
use App\Services\LeaveCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * 9.6: a company that starts using the app in June gives, in the Excel import,
 * each employee's days carried in from last year and the days already taken
 * this year; the app adds the days earned since 1 January.
 */

uses(RefreshDatabase::class);

// Monday 15 June 2026: five full months earned.
beforeEach(function () {
    Storage::fake('uploads');
    $this->travelTo('2026-06-15 10:00:00');
});

const OPENING_HEADINGS = ['Nom complet', 'E-mail professionnel', "Date d'embauche", 'Report année précédente (jours)', 'Congés déjà pris cette année (jours)'];

/** @param list<list<string>> $rows */
function openingFile(array $rows): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(OPENING_HEADINGS, null, 'A1');
    foreach ($rows as $r => $row) {
        foreach ($row as $c => $value) {
            $sheet->setCellValueExplicit([$c + 1, $r + 2], $value, DataType::TYPE_STRING);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'employes.xlsx', null, null, true);
}

function uploadOpening(User $actor, array $rows): string
{
    $response = test()->actingAs($actor)->post('/admin/import', ['file' => openingFile($rows)]);
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['fichier'];
}

function leaveCalc(): LeaveCalculator
{
    return app(LeaveCalculator::class);
}

test('a company starting in June gets the right balances', function () {
    $rh = User::factory()->create(['role' => Role::Hr]);
    // Hired in 2018: 8 years of service on 1 January, so 18 + 1.5 = 19.5 days a year.
    $token = uploadOpening($rh, [['Karim Alami', 'karim@atlas.ma', '01/03/2018', '4', '7,5']]);

    $this->actingAs($rh)->get("/admin/import?fichier={$token}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('check.errors', 0)
            ->where('check.rows.0.opening', ['year' => 2026, 'carried' => 4, 'taken' => 7.5]));
    $this->actingAs($rh)->post("/admin/import/{$token}/confirm")->assertSessionHasNoErrors();

    $karim = User::where('email', 'karim@atlas.ma')->sole();
    $balance = leaveCalc()->balance($karim);

    // Earned by today: 5 months × 19.5 / 12 = 8.125 → 8. Then 8 + 4 carried − 7.5 taken.
    expect($balance['earnedDays'])->toEqual(8.0)
        ->and($balance['carriedDays'])->toEqual(4.0)
        ->and($balance['usedDays'])->toEqual(7.5)
        ->and($balance['openingTakenDays'])->toEqual(7.5)
        ->and($balance['remainingDays'])->toEqual(4.5)
        // Taken days use the carried ones first (they would expire on 31 March).
        ->and($balance['carryUsedDays'])->toEqual(4.0)
        // Payroll and indicators read the same days.
        ->and(leaveCalc()->usedDaysUntil($karim->id, 2026, '2026-06-30'))->toEqual(7.5);

    // A leave request fits only in what is left: 5 days is too much, 4 is fine.
    expect(leaveCalc()->yearOverAllowance($karim->id, LeaveType::Annual, '2026-06-22', '2026-06-26'))->toBe(2026)
        ->and(leaveCalc()->yearOverAllowance($karim->id, LeaveType::Annual, '2026-06-22', '2026-06-25'))->toBeNull();

    // Next year, the unused days of 2026 carry over as usual: 19.5 earned + 4 carried − 7.5 taken.
    $this->travelTo('2027-01-11 10:00:00');
    expect(leaveCalc()->carriedOver($karim->fresh(), 2027))->toEqual(16.0);
});

test('days taken in the app after the switch add to those taken before', function () {
    $rh = User::factory()->create(['role' => Role::Hr]);
    $token = uploadOpening($rh, [['Karim Alami', 'karim@atlas.ma', '01/03/2018', '', '3']]);
    $this->actingAs($rh)->post("/admin/import/{$token}/confirm")->assertSessionHasNoErrors();
    $karim = User::where('email', 'karim@atlas.ma')->sole();

    Demande::create([
        'user_id' => $karim->id, 'date_demande' => '2026-06-15', 'date_debut' => '2026-06-22', 'date_fin' => '2026-06-23',
        'type_conge' => 'annuel', 'etat' => 'acceptée',
    ]);

    expect(leaveCalc()->balance($karim)['usedDays'])->toEqual(5.0)
        ->and(leaveCalc()->balance($karim)['remainingDays'])->toEqual(3.0);
});

test('opening balances are checked row by row', function () {
    $rh = User::factory()->create(['role' => Role::Hr]);
    $old = User::factory()->create(['name' => 'Ancien Compte', 'email' => 'ancien@atlas.ma', 'hire_date' => '2020-01-01']);
    $old->forceFill(['created_at' => '2025-03-01'])->save();

    $token = uploadOpening($rh, [
        ['Nora Benali', 'nora@atlas.ma', '01/02/2026', '3', ''],      // hired this year: nothing to carry
        ['Youssef Idrissi', 'youssef@atlas.ma', '01/01/2019', 'abc', '2,25'],
        ['Ancien Compte', 'ancien@atlas.ma', '', '', '2'],            // in the app since 2025
        ['Hind Tazi', 'hind@atlas.ma', '01/01/2019', '0', '12'],       // more than earned: warning only
    ]);

    $this->actingAs($rh)->get("/admin/import?fichier={$token}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('check.errors', 3)
            ->where('check.rows.0.errors.0', "Report année précédente : embauché(e) cette année, il n'y a rien à reporter.")
            ->where('check.rows.1.errors', [
                'Report année précédente (jours) : un nombre de jours positif, par demi-journée (ex. 7,5).',
                'Congés déjà pris cette année (jours) : un nombre de jours positif, par demi-journée (ex. 7,5).',
            ])
            ->where('check.rows.2.errors.0', "Solde d'ouverture : Ancien Compte utilise l'application depuis une année précédente, son solde y est déjà calculé.")
            ->where('check.rows.3.errors', [])
            ->where('check.rows.3.warnings.0', "Solde d'ouverture négatif : 4 jour(s) pris en avance sur les jours acquis."));
});

test('without the opening columns nothing changes', function () {
    $employee = User::factory()->create(['hire_date' => '2018-03-01']);

    expect(leaveCalc()->balance($employee)['openingTakenDays'])->toEqual(0.0)
        ->and(leaveCalc()->carriedOver($employee, 2026))->toEqual(0.0);
});
