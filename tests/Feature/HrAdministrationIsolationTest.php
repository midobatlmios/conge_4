<?php

use App\Models\DisciplinaryCase;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\MedicalVisit;
use App\Models\WorkAccident;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\TwoCompanies;

/* 7.5 to 7.7: cases, equipment, visits, accidents and their files stay in their company. */

uses(RefreshDatabase::class, TwoCompanies::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    Storage::fake('uploads');
    app(CurrentCompany::class)->run($this->a->company, function () {
        $user = ['user_id' => $this->a->employee->id];
        $this->case = DisciplinaryCase::create($user + ['sanction' => 'mise_a_pied', 'facts_on' => '2026-06-10', 'noticed_on' => '2026-06-10', 'facts' => 'Faits de A']);
        $this->item = EquipmentItem::create(['kind' => 'badge', 'name' => 'Badge de A', 'reference' => 'A-1']);
        $this->handover = EquipmentHandover::create($user + ['handed_on' => '2026-06-10']);
        $this->handover->assignments()->create(['equipment_item_id' => $this->item->id, 'condition_out' => 'bon']);
        MedicalVisit::create($user + ['kind' => 'periodique', 'planned_on' => '2026-06-20', 'doctor' => 'Docteur de A']);
        WorkAccident::create($user + ['kind' => 'travail', 'occurred_at' => '2026-06-12 09:00', 'place' => 'Lieu de A', 'circumstances' => 'x', 'reported_on' => '2026-06-12']);
        Storage::disk('uploads')->put('companies/1/hr-files/a.pdf', 'x');
        $this->file = $this->case->files()->create(['original_name' => 'a.pdf', 'path' => 'companies/1/hr-files/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);
    });
});

test('company B gets 404 on company A\'s case, papers and files', function () {
    $this->actingAs($this->a->hr)->get("/admin/disciplinaire/{$this->case->id}")->assertOk();
    $this->get("/admin/fichiers-rh/{$this->file->id}")->assertOk();

    $this->assertNotFoundFor($this->b->admin,
        "/admin/disciplinaire/{$this->case->id}",
        "/admin/disciplinaire/{$this->case->id}/decision",
        "/admin/fichiers-rh/{$this->file->id}",
        "/admin/materiel/remises/{$this->handover->id}/bon",
    );
});

test('company B\'s pages and reminders show none of company A\'s records', function () {
    $texts = [
        '/admin/disciplinaire' => [$this->case->number, $this->a->employee->name],
        '/admin/materiel' => ['Badge de A', $this->a->employee->name],
        '/admin/sante-travail' => ['Docteur de A', 'Lieu de A', $this->a->employee->name],
        '/admin/overview' => ["/admin/disciplinaire/{$this->case->id}", 'Accidents du travail'],
    ];
    foreach ($texts as $url => $expected) {
        $seen = json_encode($this->actingAs($this->a->admin)->get($url)->inertiaPage()['props'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($expected as $text) {
            $this->assertStringContainsString($text, $seen);
        }
        $this->assertCannotSee($this->actingAs($this->b->admin)->get($url), ...$expected);
    }
});

test('company B cannot use company A\'s employee or equipment', function () {
    $this->actingAs($this->b->hr);
    $this->post('/admin/disciplinaire', ['user_id' => $this->a->employee->id])->assertSessionHasErrors('user_id');
    $this->post('/admin/visites-medicales', ['user_id' => $this->a->employee->id])->assertSessionHasErrors('user_id');
    $this->post('/admin/accidents-travail', ['user_id' => $this->a->employee->id])->assertSessionHasErrors('user_id');
    $this->post('/admin/materiel/remises', [
        'user_id' => $this->b->employee->id, 'handed_on' => '2026-06-15', 'items' => [['id' => $this->item->id, 'condition' => 'bon']],
    ])->assertSessionHasErrors('items.0.id');

    // Case numbers and serial numbers are counted per company.
    $this->post('/admin/materiel', ['kind' => 'badge', 'name' => 'Badge B', 'reference' => 'A-1'])->assertSessionHasNoErrors();
    $this->post('/admin/disciplinaire', ['user_id' => $this->b->employee->id, 'sanction' => 'avertissement', 'facts_on' => '2026-06-10', 'noticed_on' => '2026-06-10', 'facts' => 'x']);
    expect(DisciplinaryCase::withoutGlobalScopes()->where('company_id', $this->b->company->id)->value('number'))->toBe('DISC-2026-001');
});
