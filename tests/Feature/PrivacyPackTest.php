<?php

use App\Models\CompanySetting;
use App\Models\PersonalDataAccess;
use App\Models\PrivacyAcceptance;
use App\Models\PrivacyNotice;
use App\Models\ProcessingActivity;
use App\Services\DataRetention;
use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\RetentionRules;
use App\Support\SupportSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\TwoCompanies;
use Tests\Support\CompanyPeople;

/** Law 09-08 pack (T4): periods per company, versions of the notice, register of processing activities. */
uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    Storage::fake('uploads');
    $this->people = ['a' => $this->a, 'b' => $this->b];
});

const PERIODS_A = ['medical_certificates_years' => 1, 'personal_data_years' => 3, 'anonymize_after_years' => 12, 'candidates_years' => 1];

function inSpace(CompanyPeople $side, Closure $do): mixed
{
    return app(CurrentCompany::class)->run($side->company->fresh(), $do);
}

/** @return array<string, mixed> */
function activityFields(array $changes = []): array
{
    return ['name' => 'Vidéosurveillance', 'purpose' => 'Sécurité', 'legal_basis' => 'Intérêt légitime', 'people' => 'Visiteurs', 'data' => 'Images', 'recipients' => 'Gardien', 'security' => 'Accès limité', 'retention' => '3 mois', 'transfers' => '', 'sensitive' => false, 'cndp_number' => '', 'cndp_filed_on' => '', ...$changes];
}

// ---------------------------------------------------------------- periods

test('the Administrateur sets the periods within the limits; retention, careers page and notice follow, for their company only', function () {
    ['a' => $a, 'b' => $b] = $this->people;
    $this->actingAs($a->hr)->put('/admin/privacy/durees', PERIODS_A)->assertForbidden();
    $this->actingAs($a->admin)->put('/admin/privacy/durees', [...PERIODS_A, 'anonymize_after_years' => 5, 'candidates_years' => 3])
        ->assertSessionHasErrors(['anonymize_after_years', 'candidates_years']);
    $this->actingAs($a->admin)->put('/admin/privacy/durees', PERIODS_A)->assertSessionHasNoErrors();

    expect(RetentionRules::all($a->company->fresh()))->toBe(PERIODS_A)
        ->and(RetentionRules::all($b->company->fresh()))->toBe(config('conge.retention'));

    // Left 4 years ago: past A's 3 years, not B's 5.
    foreach ([$a, $b] as $side) {
        $side->employee->forceFill(['deactivated_at' => now()->subYears(4)])->save();
        inSpace($side, fn () => $side->employee->profile()->create(['city' => 'Rabat']));
    }
    expect(inSpace($a, fn () => app(DataRetention::class)->due()['personal']->count()))->toBe(1)
        ->and(inSpace($b, fn () => app(DataRetention::class)->due()['personal']->count()))->toBe(0)
        ->and(inSpace($a, fn () => json_encode(PrivacyNotice::query()->latest('number')->first()->content, JSON_UNESCAPED_UNICODE)))->toContain('3 ans après votre départ')
        ->and(inSpace($a, fn () => PersonalDataAccess::where('action', 'privacy_settings')->sole()->detail))->toContain('dossier 5 → 3 ans');
    // Saving deleted nothing.
    expect(DB::table('employee_profiles')->count())->toBe(2);
});

// ---------------------------------------------------------------- notice

test('a change of substance asks everyone again, a new contact does not; every version and acceptance is kept', function () {
    ['a' => $a, 'b' => $b] = $this->people;
    $employee = $a->employee;
    $this->actingAs($employee)->get('/dashboard')->assertOk();
    $this->actingAs($a->admin)->get('/admin/privacy')->assertInertia(fn ($page) => $page->has('versions', 1)->where('versions.0.number', 1));

    // The contact: a new version, nobody is asked.
    inSpace($a, fn () => CompanySetting::current()->fill(['privacy_contact' => 'donnees@a.test'])->save());
    $this->actingAs($a->admin)->get('/admin/privacy')->assertInertia(fn ($page) => $page->has('versions', 2)->where('versions.0.must_accept', false));
    $this->actingAs($employee->fresh())->get('/dashboard')->assertOk();

    // The periods: everyone, once.
    $this->actingAs($a->admin)->put('/admin/privacy/durees', PERIODS_A);
    $this->actingAs($employee->fresh())->get('/dashboard')->assertRedirect('/protection-des-donnees');
    $this->actingAs($employee->fresh())->get('/protection-des-donnees')
        ->assertInertia(fn ($page) => $page->where('notice.number', 3)->where('changed', true)->where('acknowledgedAt', null));
    // Someone who had the old page open.
    $this->actingAs($employee->fresh())->post('/protection-des-donnees/accept', ['number' => 1])->assertRedirect('/protection-des-donnees');
    $this->actingAs($employee->fresh())->post('/protection-des-donnees/accept', ['number' => 3])->assertRedirect('/dashboard');
    $this->actingAs($employee->fresh())->get('/dashboard')->assertOk();

    expect(inSpace($a, fn () => PrivacyAcceptance::where('user_id', $employee->id)->orderBy('notice_number')->pluck('notice_number')->all()))->toBe([1, 3]);
    // The other company is not concerned.
    $this->actingAs($b->employee)->get('/dashboard')->assertOk();
    expect($b->company->fresh()->privacy_notice_required)->toBe(1);
});

test('after the update, those who accepted the old text read the new one; both texts are kept', function () {
    $a = $this->people['a'];
    // As the migration leaves a company already in use.
    $a->company->forceFill(['privacy_text_version' => 1, 'privacy_notice_required' => 1])->save();

    $this->actingAs($a->employee->fresh())->get('/dashboard')->assertRedirect('/protection-des-donnees');

    $versions = inSpace($a, fn () => PrivacyNotice::query()->orderBy('number')->get());
    expect($versions->pluck('number')->all())->toBe([1, 2])
        ->and(collect($versions[0]->content)->pluck('title'))->not->toContain('Ce qui est obligatoire')
        ->and(collect($versions[1]->content)->pluck('title'))->toContain('Ce qui est obligatoire', 'Où sont vos données')
        ->and($a->company->fresh()->privacy_text_version)->toBe(PrivacyNotices::TEXT_VERSION);
});

test('the CNDP steps are dated; saying where data is kept changes the notice', function () {
    $a = $this->people['a'];
    $this->actingAs($a->admin)->get('/admin/privacy')->assertOk();
    $this->actingAs($a->admin)->put('/admin/privacy/demarches', ['authorization_on' => now()->addDay()->toDateString(), 'hosting' => 'mars'])
        ->assertSessionHasErrors(['authorization_on', 'hosting']);
    $this->actingAs($a->admin)->put('/admin/privacy/demarches', ['authorization_on' => '2026-01-15', 'transfer_on' => null, 'hosting' => 'etranger'])->assertSessionHasNoErrors();

    $this->actingAs($a->admin->fresh())->get('/admin/privacy')->assertRedirect('/protection-des-donnees');
    $this->actingAs($a->admin->fresh())->post('/protection-des-donnees/accept');
    $this->actingAs($a->admin->fresh())->get('/admin/privacy')
        ->assertInertia(fn ($page) => $page->where('steps.authorization_on', '2026-01-15')->where('steps.hosting', 'etranger')->where('acknowledged', 1));
});

// ---------------------------------------------------------------- register

test('the register is proposed, corrected and exported; a removed entry does not come back', function () {
    $a = $this->people['a'];
    $this->actingAs($a->hr)->get('/admin/privacy/registre')->assertForbidden();
    $this->actingAs($a->admin)->get('/admin/privacy/registre')
        ->assertInertia(fn ($page) => $page->component('Admin/ProcessingRegister')->has('activities', 9)->where('activities.0.retention', null)->where('activities.0.retention_text', "5 ans après le départ de l'employé."));

    $this->actingAs($a->admin)->put('/admin/privacy/durees', PERIODS_A);
    $a->admin->fresh()->forceFill(['privacy_notice_number' => 99])->save();
    $admin = $a->admin->fresh();
    $this->actingAs($admin)->get('/admin/privacy/registre')->assertInertia(fn ($page) => $page->where('activities.0.retention_text', "3 ans après le départ de l'employé."));

    $this->actingAs($admin)->post('/admin/privacy/registre', activityFields(['name' => '=2+2']))->assertSessionHasNoErrors();
    [$first, $second] = inSpace($a, fn () => ProcessingActivity::query()->orderBy('id')->take(2)->get()->all());
    $this->actingAs($admin)->put("/admin/privacy/registre/{$first->id}", activityFields(['name' => 'Dossiers', 'cndp_number' => 'A-RH-1']))->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete("/admin/privacy/registre/{$second->id}")->assertSessionHasNoErrors();
    $this->actingAs($admin)->get('/admin/privacy/registre')->assertInertia(fn ($page) => $page->has('activities', 9)->where('activities.0.name', 'Dossiers')->where('activities.0.cndp_number', 'A-RH-1'));

    expect($this->actingAs($admin)->get('/admin/privacy/registre/pdf')->assertOk()->getContent())->toStartWith('%PDF');
    $file = $this->actingAs($admin)->get('/admin/privacy/registre/excel')->assertOk()->baseResponse->getFile()->getPathname();
    $book = IOFactory::load($file);
    expect($book->getSheetNames())->toBe(['Registre', 'Versions de la notice', 'Acceptations'])
        // Text, not a formula.
        ->and(collect($book->getSheet(0)->toArray())->pluck(0))->toContain('=2+2')
        ->and($book->getSheet(2)->getHighestRow())->toBeGreaterThan(1);
});

test('company B never sees or changes company A\'s register, notices and acceptances', function () {
    ['a' => $a, 'b' => $b] = $this->people;
    $entry = inSpace($a, function () {
        ProcessingActivity::register();

        return ProcessingActivity::create(activityFields(['name' => 'Secret de A']));
    });
    $a->employee->forceFill(['name' => 'Salariée de A'])->save();

    $this->assertCannotSee($this->actingAs($b->admin)->get('/admin/privacy/registre'), 'Secret de A');
    $this->assertCannotSee($this->actingAs($b->admin)->get('/admin/privacy/registre/excel'), 'Secret de A', 'Salariée de A');
    $this->actingAs($b->admin)->put("/admin/privacy/registre/{$entry->id}", activityFields())->assertNotFound();
    $this->actingAs($b->admin)->delete("/admin/privacy/registre/{$entry->id}")->assertNotFound();
    // A does see it.
    $this->actingAs($a->admin)->get('/admin/privacy/registre')->assertInertia(fn ($page) => $page->where('activities.9.name', 'Secret de A'));
});

test('a support visit takes no personal data away, and is never asked to accept the notice', function () {
    $a = $this->people['a'];
    $a->company->forceFill(['support_access_until' => now()->addDay()])->save();
    $a->admin->forceFill(['privacy_acknowledged_at' => null])->save();
    $visit = fn () => $this->actingAs($a->admin->fresh())->withSession([SupportSession::KEY => ['platform_admin_id' => 1, 'name' => 'Support', 'company_id' => $a->company->id, 'user_id' => $a->admin->id, 'expires_at' => now()->addHour()->toIso8601String()]]);

    $visit()->get('/admin/privacy/registre')->assertOk();
    $visit()->get('/admin/privacy/registre/excel')->assertForbidden();
    $visit()->get('/protection-des-donnees/export')->assertForbidden();
    $visit()->get("/admin/users/{$a->employee->id}/data-export")->assertForbidden();
});
