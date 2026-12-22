<?php

use App\Enums\Role;
use App\Enums\SkillLevel;
use App\Models\EmployeeSkill;
use App\Models\Review;
use App\Models\ReviewCampaign;
use App\Models\Skill;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

/* 7.2: training plan, sessions, attendance, OFPPT / CSF refund, skills matrix. */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    $this->hr = User::factory()->create(['role' => Role::Hr, 'name' => 'Rita RH']);
    $this->paie = User::factory()->create(['role' => Role::Payroll]);
    $this->manager = User::factory()->create(['role' => Role::User]);
    $this->employee = User::factory()->create(['role' => Role::User, 'name' => 'Sara Alami', 'manager_id' => $this->manager->id]);
});

function trainingSession(array $attributes = [], array $training = []): TrainingSession
{
    $training = Training::create(['year' => 2026, 'title' => 'Excel avancé', 'budget' => 12000, ...$training]);

    return $training->sessions()->create(['starts_on' => '2026-06-10', 'ends_on' => '2026-06-11', 'hours' => 12, 'cost' => 10000, ...$attributes]);
}

test('HR plans a training from a review need, then a session with participants who are told', function () {
    $campaign = ReviewCampaign::create(['year' => 2026, 'status' => 'open']);
    $review = Review::create(['review_campaign_id' => $campaign->id, 'user_id' => $this->employee->id, 'status' => 'comment', 'training_needs' => 'Tableaux croisés']);
    // Still being written by the manager: not a need yet.
    Review::create(['review_campaign_id' => $campaign->id, 'user_id' => $this->manager->id, 'status' => 'manager', 'training_needs' => 'Brouillon']);

    $this->actingAs($this->hr)->get('/admin/formations?year=2026')->assertInertia(fn (Assert $page) => $page
        ->has('needs', 1)->where('needs.0.name', 'Sara Alami')->where('needs.0.training_id', null));

    $this->post('/admin/formations', ['year' => 2026, 'title' => 'Excel avancé', 'budget' => 12000, 'review_id' => $review->id])->assertSessionHasNoErrors();
    $training = Training::sole();
    expect($review->fresh()->training_id)->toBe($training->id);

    $this->post("/admin/formations/{$training->id}/sessions", ['starts_on' => '2026-07-06', 'ends_on' => '2026-07-07', 'hours' => 12, 'cost' => 10000])->assertSessionHasNoErrors();
    $session = TrainingSession::sole();
    // The person whose review asked for it is suggested.
    $this->get("/admin/formations/sessions/{$session->id}")->assertInertia(fn (Assert $page) => $page->where('suggested', [$this->employee->id]));

    $this->put("/admin/formations/sessions/{$session->id}/participants", ['user_ids' => [$this->employee->id]])->assertSessionHasNoErrors();
    expect($this->employee->notifications()->sole()->data['message'])->toBe('Vous êtes inscrit à la formation « Excel avancé » du 06/07/2026.');

    // Saving the same list again tells nobody twice.
    $this->put("/admin/formations/sessions/{$session->id}/participants", ['user_ids' => [$this->employee->id, $this->manager->id]]);
    expect($this->employee->notifications()->count())->toBe(1)->and($session->participants()->count())->toBe(2);

    $this->actingAs($this->employee)->get('/formations')->assertInertia(fn (Assert $page) => $page
        ->has('trainings', 1)->where('trainings.0.status', 'registered')->where('team', null));
});

test('attendance records hours and the level reached, and closes the session', function () {
    $skill = Skill::create(['name' => 'Excel']);
    $session = trainingSession([], ['skill_id' => $skill->id]);
    $present = $session->participants()->create(['user_id' => $this->employee->id]);
    $absent = $session->participants()->create(['user_id' => $this->manager->id]);
    $url = "/admin/formations/sessions/{$session->id}/presence";

    // More hours than the session lasts, or a missing answer.
    $this->actingAs($this->hr)->put($url, ['attendance' => [['id' => $present->id, 'status' => 'present', 'hours' => 13]]])->assertSessionHasErrors('attendance.0.hours');
    $this->put($url, ['attendance' => [['id' => $present->id, 'status' => 'registered']]])->assertSessionHasErrors('attendance.0.status');

    $this->put($url, ['attendance' => [
        ['id' => $present->id, 'status' => 'present', 'hours' => 9, 'level_after' => 3],
        ['id' => $absent->id, 'status' => 'absent', 'hours' => 5, 'level_after' => 4],
    ]])->assertSessionHasNoErrors();

    expect($session->fresh()->status)->toBe('done')
        ->and($present->fresh()->hours)->toBe(9.0)
        ->and($absent->fresh()->hours)->toBe(0.0)
        ->and(EmployeeSkill::sole())->user_id->toBe($this->employee->id)->level->toBe(SkillLevel::Autonomous);

    $this->get('/admin/formations?year=2026')->assertInertia(fn (Assert $page) => $page
        ->where('totals.budget', 12000)->where('totals.cost_done', 10000)->where('totals.people_trained', 1)->where('totals.hours', 9));

    // What took place cannot be erased.
    $this->delete("/admin/formations/sessions/{$session->id}")->assertSessionHas('error');
    $this->delete("/admin/formations/{$session->training_id}")->assertSessionHas('error');
    $this->put("/admin/formations/sessions/{$session->id}/participants", ['user_ids' => []])->assertForbidden();
    expect($session->participants()->count())->toBe(2);
});

test('attendance waits for the first day; HR cannot record their own level', function () {
    $skill = Skill::create(['name' => 'Excel']);
    $session = trainingSession(['starts_on' => '2026-06-16', 'ends_on' => '2026-06-17'], ['skill_id' => $skill->id]);
    $own = $session->participants()->create(['user_id' => $this->hr->id]);
    $sheet = ['attendance' => [['id' => $own->id, 'status' => 'present', 'level_after' => 4]]];

    $this->actingAs($this->hr)->put("/admin/formations/sessions/{$session->id}/presence", $sheet)->assertSessionHas('error');
    expect($session->fresh()->status)->toBe('planned');

    $this->travelTo('2026-06-17');
    $this->put("/admin/formations/sessions/{$session->id}/presence", $sheet)->assertSessionHas('success');
    expect($own->fresh())->status->toBe('present')->hours->toBe(12.0)->level_after->toBeNull()
        ->and(EmployeeSkill::count())->toBe(0);
});

test('a session\'s OFPPT / CSF refund is followed until paid', function () {
    $session = trainingSession();
    $url = "/admin/formations/sessions/{$session->id}/remboursement";

    $this->actingAs($this->hr)->put($url, ['refund_status' => 'to_file', 'refund_expected' => 7000])->assertSessionHasNoErrors();
    $this->get('/admin/formations?year=2026')->assertInertia(fn (Assert $page) => $page
        ->where('totals.refund_expected', 7000)->where('totals.refunds_to_file', 1)
        ->where('trainings.0.sessions.0.refund_deadline', '2027-04-30')->where('trainings.0.sessions.0.refund_late', false));

    $this->travelTo('2027-05-02');
    expect($session->fresh()->summary()['refund_late'])->toBeTrue();

    // More than the session cost, or refunded without saying how much.
    $this->put($url, ['refund_status' => 'filed', 'refund_filed_on' => '2027-03-01', 'refund_expected' => 10001])->assertSessionHasErrors('refund_expected');
    $this->put($url, ['refund_status' => 'refunded', 'refund_filed_on' => '2027-03-01'])->assertSessionHasErrors(['refund_received', 'refund_received_on']);

    $this->put($url, ['refund_status' => 'refunded', 'refund_expected' => 7000, 'refund_filed_on' => '2027-03-01', 'refund_received' => 6500, 'refund_received_on' => '2027-04-20'])->assertSessionHasNoErrors();
    $this->get('/admin/formations?year=2026')->assertInertia(fn (Assert $page) => $page->where('totals.refund_expected', 0)->where('totals.refund_received', 6500));
});

test('cancelling a session tells its participants and leaves the totals', function () {
    $session = trainingSession(['starts_on' => '2026-07-01', 'ends_on' => '2026-07-02']);
    $session->participants()->create(['user_id' => $this->employee->id]);

    $this->actingAs($this->hr)->put("/admin/formations/sessions/{$session->id}", ['starts_on' => '2026-07-01', 'ends_on' => '2026-07-02', 'hours' => 12, 'cost' => 10000, 'status' => 'cancelled'])->assertSessionHasNoErrors();

    expect($this->employee->notifications()->sole()->data['message'])->toContain('est annulée');
    $this->get('/admin/formations?year=2026')->assertInertia(fn (Assert $page) => $page->where('totals.cost', 0));
    $this->actingAs($this->employee)->get('/formations')->assertInertia(fn (Assert $page) => $page->has('trainings', 0));
});

test('skills: HR sets anyone\'s level, a manager their team\'s, nobody their own', function () {
    $this->actingAs($this->hr)->post('/admin/competences', ['name' => 'Excel'])->assertSessionHasNoErrors();
    $this->post('/admin/competences', ['name' => 'Excel'])->assertSessionHasErrors('name');
    $skill = Skill::sole();
    $url = fn (User $user) => "/competences/{$skill->id}/employes/{$user->id}";

    $this->put($url($this->hr), ['level' => 4])->assertForbidden();
    $this->put($url($this->manager), ['level' => 2])->assertSessionHasNoErrors();

    $this->actingAs($this->manager)->put($url($this->employee), ['level' => 3])->assertSessionHasNoErrors();
    $this->put($url($this->paie), ['level' => 3])->assertForbidden();
    $this->put($url($this->employee), ['level' => 9])->assertSessionHasErrors('level');
    $this->get('/formations')->assertInertia(fn (Assert $page) => $page
        ->has('skills', 1)->has('team.people', 1)->where('team.people.0.levels', [$skill->id => 3]));

    $this->actingAs($this->employee)->put($url($this->employee), ['level' => 4])->assertForbidden();
    $this->put($url($this->manager), ['level' => 1])->assertForbidden();
    $this->actingAs($this->hr)->get("/admin/users/{$this->employee->id}")->assertInertia(fn (Assert $page) => $page->where('skills.0.level_label', 'Autonome'));

    // An empty level clears it.
    $this->put($url($this->employee), ['level' => null]);
    expect(EmployeeSkill::where('user_id', $this->employee->id)->exists())->toBeFalse();
});

test('Paie reads the plan but changes nothing; employees cannot open it', function () {
    $session = trainingSession();

    $this->actingAs($this->paie)->get('/admin/formations')->assertOk();
    $this->get("/admin/formations/sessions/{$session->id}")->assertOk();
    $this->get('/admin/competences')->assertOk();
    $this->post('/admin/formations', ['year' => 2026, 'title' => 'x', 'budget' => 0])->assertForbidden();
    $this->put("/admin/formations/sessions/{$session->id}/remboursement", ['refund_status' => 'to_file'])->assertForbidden();

    $this->actingAs($this->employee)->get('/admin/formations')->assertForbidden();
    $this->get('/admin/competences')->assertForbidden();
});
