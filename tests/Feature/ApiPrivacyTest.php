<?php

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\PrivacyNotice;
use App\Models\ProcessingActivity;
use App\Models\User;
use App\Notifications\HrDailySummary;
use App\Services\PersonalDataExport;
use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\RetentionRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CallsApi;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/*
 * Law 09-08 and connected programs (T7): people are told which ones read what
 * about them (notice, data export), the register keeps them all, and the
 * Administrateur hears before a key ends.
 */

uses(RefreshDatabase::class, TwoCompanies::class, CallsApi::class);

beforeEach(fn () => $this->travelTo('2026-12-24 08:00:00')); // a Thursday

function apiPrivacyIn(CompanyPeople $side, Closure $do): mixed
{
    return app(CurrentCompany::class)->run($side->company->fresh(), $do);
}

function apiPrivacyVersion(CompanyPeople $side): PrivacyNotice
{
    return apiPrivacyIn($side, fn () => app(PrivacyNotices::class)->current(app(CurrentCompany::class)->get()));
}

/** What the notice in force says about who sees people's data. */
function apiPrivacyNotice(CompanyPeople $side): string
{
    return collect(apiPrivacyVersion($side)->content)->where('title', 'Qui y a accès')->flatMap(fn (array $section) => $section['blocks'])
        ->flatMap(fn (array $block) => $block['items'] ?? [$block['text']])->implode("\n");
}

function apiPrivacyKey(string $text): ApiKey
{
    return ApiKey::findByText($text) ?? throw new RuntimeException('No such key.');
}

/** @return array<string, mixed>|null The register's entry about connected programs, as its page shows it. */
function apiPrivacyEntry(CompanyPeople $side): ?array
{
    return apiPrivacyIn($side, fn () => ProcessingActivity::register()->firstWhere('name', 'Logiciels connectés')?->present());
}

/** The lines about keys in the summary $user gets this morning. */
function apiPrivacyReminder(User $user): string
{
    Notification::fake();
    test()->artisan('reminders:send')->assertSuccessful();

    return Notification::sent($user, HrDailySummary::class)
        ->flatMap(fn (HrDailySummary $summary) => $summary->toMail($user)->introLines)
        ->skipUntil(fn (string $line) => str_contains($line, 'Connexions API'))->implode("\n");
}

// ---------------------------------------------------------------- notice

test('the notice names the programs working today and what each reads', function () {
    ['a' => $a, 'b' => $b] = ['a' => $this->a, 'b' => $this->b];
    $payroll = apiPrivacyKey($this->apiKey($a->company, attributes: ['purpose' => 'Préparer la paie.', 'provider' => 'Cabinet Alami']));
    $this->apiKey($a->company, [ApiPermission::Absences, ApiPermission::Balances], ['name' => 'Badgeuse', 'purpose' => 'Ouvrir les portes', 'expires_on' => '2027-01-10']);
    // The next key of a program that has one: named once.
    $this->apiKey($a->company, attributes: ['purpose' => 'Préparer la paie.', 'provider' => 'Cabinet Alami']);

    $record = 'nom, matricule, e-mail professionnel, poste, département, site, responsable, dates d\'entrée et de sortie';
    expect(apiPrivacyNotice($a))
        ->toContain('Logiciels connectés par l\'entreprise : ils lisent les données indiquées, sans pouvoir les modifier.')
        ->toContain('Badgeuse (Ouvrir les portes) : votre nom, votre matricule, vos jours d\'absence et votre solde de congés, sans le motif des absences ;')
        ->toContain('Logiciel de paie (Préparer la paie ; prestataire : Cabinet Alami) : votre fiche professionnelle, vos demandes de congé, vos jours d\'absence et votre solde de congés, avec le motif des absences, maladie comprise.')
        ->toContain("Votre fiche professionnelle : {$record}.")
        ->and(substr_count(apiPrivacyNotice($a), 'Logiciel de paie ('))->toBe(1)
        ->and(apiPrivacyNotice($b))->not->toContain('Logiciels connectés');

    // The employee reads it on their page, B's does not.
    $this->actingAs($a->employee)->get('/protection-des-donnees')->assertOk()->assertSee('Badgeuse');
    $this->assertCannotSee($this->actingAs($b->employee)->get('/protection-des-donnees'), 'Badgeuse', 'Logiciel de paie');

    // Ended: the door's key on its own, payroll's by the Administrateur.
    $this->travelTo('2027-01-11 08:00');
    expect(apiPrivacyNotice($a))->not->toContain('Badgeuse')->toContain('Logiciel de paie');
    apiPrivacyIn($a, fn () => ApiKey::query()->where('name', $payroll->name)->get()->each->revoke($a->admin));
    expect(apiPrivacyNotice($a))->not->toContain('Logiciel');
});

test('everyone accepts again for the first program and the first told why people are away; the page says so before', function () {
    $a = $this->a;
    // What the page announces, then what happened: the number of the version everyone must accept.
    $announced = fn (bool $reasons = false) => apiPrivacyIn($a, fn () => app(PrivacyNotices::class)->connectionMustBeAccepted($reasons));
    $required = fn () => apiPrivacyVersion($a)->must_accept;
    $start = apiPrivacyVersion($a)->number;

    expect($announced())->toBeTrue()->and($announced(true))->toBeTrue();
    $first = apiPrivacyKey($this->apiKey($a->company, [ApiPermission::Employees]));
    expect($required())->toBeTrue()->and($a->company->fresh()->privacy_notice_required)->toBe($start + 1);

    // Another one: named in a new version, nobody is asked.
    expect($announced())->toBeFalse();
    $this->apiKey($a->company, [ApiPermission::Leaves], ['name' => 'Tableau de bord']);
    expect($required())->toBeFalse()->and(apiPrivacyVersion($a)->number)->toBe($start + 2)
        ->and($a->company->fresh()->privacy_notice_required)->toBe($start + 1);

    expect($announced(true))->toBeTrue();
    $this->apiKey($a->company, [ApiPermission::Absences, ApiPermission::Reasons], ['name' => 'Mutuelle']);
    expect($required())->toBeTrue()->and($a->company->fresh()->privacy_notice_required)->toBe($start + 3)
        ->and($announced(true))->toBeFalse();

    // Less is read than before: the text follows, nobody is asked.
    apiPrivacyIn($a, fn () => $first->revoke($a->admin));
    expect($required())->toBeFalse()->and($a->company->fresh()->privacy_notice_required)->toBe($start + 3)
        ->and($announced())->toBeFalse();

    // Nothing of this concerned B.
    expect(apiPrivacyVersion($this->b)->number)->toBe(1);
});

test('a company that never connected a program keeps the notice its people accepted before the API existed', function () {
    // This exact formula was in use before: any other result has everyone accept again on the day of the update.
    $before = hash('sha256', (string) json_encode([PrivacyNotices::TEXT_VERSION, RetentionRules::all($this->a->company), $this->a->company->hosting()]));

    expect(apiPrivacyVersion($this->a)->substance)->toBe($before)
        ->and(apiPrivacyNotice($this->a))->not->toContain('Logiciels connectés');
});

// ---------------------------------------------------------------- register

test('the register gets its entry with the first program and keeps every program since', function () {
    ['a' => $a, 'b' => $b] = ['a' => $this->a, 'b' => $this->b];
    expect(apiPrivacyEntry($a))->toBeNull();

    $door = apiPrivacyKey($this->apiKey($a->company, [ApiPermission::Employees], ['name' => 'Badgeuse', 'purpose' => 'Ouvrir les portes', 'cndp_authorised_on' => '2026-12-01']));
    expect(apiPrivacyEntry($a))->sensitive->toBeFalse()->recipients_text->toBe(implode("\n", [
        'Les logiciels ci-dessous, en lecture seule, et ceux qui les gèrent.',
        '- Badgeuse (Ouvrir les portes) : employés. Connecté depuis le 24/12/2026, clé valable jusqu\'au 24/12/2027. Autorisation de la CNDP du 01/12/2026.',
    ]));

    // Revoked, it may have kept what it read: still there, after those working. The other one is told why people are away.
    $this->travelTo('2027-02-01 08:00');
    apiPrivacyIn($a, fn () => $door->revoke($a->admin));
    $this->apiKey($a->company, [ApiPermission::Absences, ApiPermission::Reasons], ['provider' => 'Cabinet Alami', 'expires_on' => '2028-02-01']);
    expect(apiPrivacyEntry($a))->sensitive->toBeTrue()->recipients_text->toBe(implode("\n", [
        'Les logiciels ci-dessous, en lecture seule, et ceux qui les gèrent.',
        '- Logiciel de paie (Préparer la paie ; prestataire : Cabinet Alami) : absences, motif des absences. Connecté depuis le 01/02/2027, clé valable jusqu\'au 01/02/2028.',
        '- Badgeuse (Ouvrir les portes) : employés. Connecté du 24/12/2026 au 01/02/2027. Autorisation de la CNDP du 01/12/2026.',
    ]));

    // The same in Excel; the PDF opens.
    $a->admin->forceFill(['privacy_notice_number' => 99])->save();
    $sheet = IOFactory::load($this->actingAs($a->admin->fresh())->get('/admin/privacy/registre/excel')->assertOk()->baseResponse->getFile()->getPathname())->getSheet(0);
    $row = collect($sheet->toArray())->firstWhere(0, 'Logiciels connectés');
    expect($row[5])->toBe('Oui')->and($row[6])->toContain('- Badgeuse (Ouvrir les portes)');
    expect($this->get('/admin/privacy/registre/pdf')->assertOk()->getContent())->toStartWith('%PDF');

    // The company's own words stay, and so does its choice to remove the entry.
    $entry = apiPrivacyIn($a, fn () => ProcessingActivity::query()->where('key', 'api')->sole());
    apiPrivacyIn($a, fn () => $entry->update(['recipients' => 'Notre paie.']));
    expect(apiPrivacyEntry($a)['recipients_text'])->toStartWith("Notre paie.\n- Logiciel de paie");
    $this->delete("/admin/privacy/registre/{$entry->id}")->assertSessionHasNoErrors();
    $this->apiKey($a->company, attributes: ['name' => 'Tableau de bord']);
    expect(apiPrivacyEntry($a))->toBeNull()
        ->and(apiPrivacyEntry($b))->toBeNull();
});

// ---------------------------------------------------------------- reminders

test('the Administrateur hears 30 days before a key ends, and just after when it was in use', function () {
    ['a' => $a, 'b' => $b] = ['a' => $this->a, 'b' => $this->b];
    $payroll = apiPrivacyKey($this->apiKey($a->company, attributes: ['expires_on' => '2027-01-24']));
    $this->apiKey($a->company, attributes: ['name' => 'Essai', 'expires_on' => '2027-01-24']);
    apiPrivacyIn($a, fn () => apiPrivacyKey($this->apiKey($a->company, attributes: ['name' => 'Retiré', 'expires_on' => '2027-01-24']))->revoke($a->admin));

    // 31 days left, then 30.
    expect(apiPrivacyReminder($a->admin))->toBe('');
    $this->travelTo('2026-12-25 08:00');
    expect(apiPrivacyReminder($a->admin))
        ->toContain('**Clés à renouveler dans « Connexions API » (2)**')->toContain('- Logiciel de paie : expire le 24/01/2027')->toContain('- Essai : expire')->not->toContain('Retiré');
    Notification::assertNotSentTo($a->employee, HrDailySummary::class);
    $this->travelTo('2026-12-28 08:00');
    expect(apiPrivacyReminder($a->hr))->toBe('')->and(apiPrivacyReminder($b->admin))->toBe('');

    // Payroll still called in January: its program just stopped working. Nobody used the trial.
    $payroll->forceFill(['last_used_at' => '2027-01-20 10:00'])->saveQuietly();
    $this->travelTo('2027-01-25 08:00');
    expect(apiPrivacyReminder($a->admin))->toContain('- Logiciel de paie : a expiré le 24/01/2027, ce logiciel ne peut plus rien lire')->not->toContain('Essai');
    // Said for a week, not for ever.
    $this->travelTo('2027-02-01 08:00');
    expect(apiPrivacyReminder($a->admin))->toBe('');
});

// ---------------------------------------------------------------- data export

test('a person\'s data export says which programs read it', function () {
    ['a' => $a, 'b' => $b] = ['a' => $this->a, 'b' => $this->b];
    $this->apiKey($a->company, [ApiPermission::Leaves], ['provider' => 'Cabinet Alami']);
    $this->apiKey($a->company, [ApiPermission::Employees, ApiPermission::Absences, ApiPermission::Reasons], ['name' => 'Badgeuse', 'purpose' => 'Ouvrir les portes']);
    apiPrivacyIn($a, fn () => apiPrivacyKey($this->apiKey($a->company, attributes: ['name' => 'Retiré']))->revoke($a->admin));

    expect(apiPrivacyIn($a, fn () => app(PersonalDataExport::class)->data($a->employee))['logiciels_connectes'])->toBe([
        ['logiciel' => 'Badgeuse', 'gere_par' => 'l\'entreprise', 'usage' => 'Ouvrir les portes',
            'donnees_lues' => 'votre fiche professionnelle (nom, matricule, e-mail professionnel, poste, département, site, responsable, dates d\'entrée et de sortie) et vos jours d\'absence, avec le motif des absences, maladie comprise'],
        ['logiciel' => 'Logiciel de paie', 'gere_par' => 'Cabinet Alami', 'usage' => 'Préparer la paie',
            'donnees_lues' => 'votre nom, votre matricule et vos demandes de congé, sans le motif des absences'],
    ])->and(apiPrivacyIn($b, fn () => app(PersonalDataExport::class)->data($b->employee))['logiciels_connectes'])->toBe([]);

    // The file itself, with its summary to read.
    $a->employee->forceFill(['privacy_notice_number' => 99])->save();
    $zip = new ZipArchive;
    $zip->open($this->actingAs($a->employee->fresh())->get('/protection-des-donnees/export')->assertOk()->baseResponse->getFile()->getPathname());
    expect($zip->getFromName('donnees.json'))->toContain('Cabinet Alami')
        ->and($zip->getFromName('resume.pdf'))->toStartWith('%PDF');
});
