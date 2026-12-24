<?php

namespace App\Http\Controllers;

use App\Enums\SkillLevel;
use App\Models\EmployeeSkill;
use App\Models\Review;
use App\Models\Skill;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Notifications\AppNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Training (roadmap 7.2). Admin and RH keep the yearly plan, its sessions,
 * attendance and the OFPPT / CSF refunds; Paie reads them. Employees see
 * their own sessions and skills on « Formations » (mine()).
 */
class TrainingController extends Controller
{
    public function index(Request $request): Response
    {
        $year = $request->integer('year') ?: now()->year;
        $trainings = Training::with(['skill:id,name', 'sessions.participants', 'needs.user:id,name'])
            ->where('year', $year)
            ->orderBy('title')
            ->get();

        return Inertia::render('Admin/Trainings', [
            'year' => $year,
            'years' => Training::distinct()->pluck('year')->push(now()->year, now()->year + 1, $year)->unique()->sortDesc()->values(),
            'trainings' => $trainings->map->present(),
            'totals' => $this->totals($trainings),
            'needs' => $this->needs($year),
            'skills' => Skill::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $training = Training::create([...$this->validateTraining($request), 'created_by' => $request->user()->id]);

        // Created from a need written in a review: that need is answered.
        if ($request->filled('review_id')) {
            $validated = $request->validate(['review_id' => ['integer', Review::existsInCompany()]]);
            Review::whereKey($validated['review_id'])->update(['training_id' => $training->id]);
        }

        return back()->with('success', 'Formation ajoutée au plan.');
    }

    public function update(Request $request, Training $training): RedirectResponse
    {
        $training->update($this->validateTraining($request));

        return back()->with('success', 'Formation enregistrée.');
    }

    /** Not once a session took place: its attendance and cost are kept. */
    public function destroy(Training $training): RedirectResponse
    {
        if ($training->sessions()->where('status', 'done')->exists()) {
            return back()->with('error', 'Une session de cette formation a déjà eu lieu : elle ne peut plus être supprimée.');
        }
        $training->delete();

        return back()->with('success', 'Formation retirée du plan.');
    }

    /** Links a review's training needs to the training that answers them (or unlinks them). */
    public function assignNeed(Request $request, Review $review): RedirectResponse
    {
        $validated = $request->validate(['training_id' => ['nullable', 'integer', Training::existsInCompany()]], [], ['training_id' => 'formation']);
        $review->update(['training_id' => $validated['training_id'] ?? null]);

        return back()->with('success', 'Besoin de formation enregistré.');
    }

    public function showSession(TrainingSession $session): Response
    {
        $session->load(['training.skill:id,name', 'training.needs:id,user_id,training_id', 'participants.user:id,name,job_title,department_id', 'participants.user.department:id,name']);

        return Inertia::render('Admin/TrainingSession', [
            'training' => ['id' => $session->training->id, 'title' => $session->training->title, 'year' => $session->training->year, 'skill' => $session->training->skill?->name],
            'session' => $session->summary(),
            'started' => $session->starts_on->lte(today()),
            'participants' => $session->participants->sortBy('user.name')->values()->map(fn (TrainingParticipant $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'name' => $p->user?->name,
                'job_title' => $p->user?->job_title,
                'department' => $p->user?->department?->name,
                'status' => $p->status,
                'status_label' => TrainingParticipant::STATUS_LABELS[$p->status],
                'hours' => $p->hours,
                'level_after' => $p->level_after?->value,
            ]),
            'people' => User::active()->orderBy('name')->get(['id', 'name']),
            // Their review asked for this training: suggested as participants.
            'suggested' => $session->training->needs->pluck('user_id')->diff($session->participants->pluck('user_id'))->values(),
            'levels' => SkillLevel::options(),
            'refundLabels' => TrainingSession::REFUND_LABELS,
        ]);
    }

    public function storeSession(Request $request, Training $training): RedirectResponse
    {
        $session = $training->sessions()->create($this->validateSession($request));

        return redirect("/admin/formations/sessions/{$session->id}")->with('success', 'Session créée : ajoutez les participants.');
    }

    public function updateSession(Request $request, TrainingSession $session): RedirectResponse
    {
        $validated = $this->validateSession($request, $session);
        $cancelled = ($validated['status'] ?? null) === 'cancelled' && $session->status !== 'cancelled';
        $session->update($validated);

        if ($cancelled) {
            $this->notifyParticipants($session, 'La session de formation « :title » du :date est annulée.');
        }

        return back()->with('success', 'Session enregistrée.');
    }

    public function destroySession(TrainingSession $session): RedirectResponse
    {
        if ($session->status === 'done') {
            return back()->with('error', 'Cette session a déjà eu lieu : elle ne peut plus être supprimée.');
        }
        $year = $session->training->year;
        $session->delete();

        return redirect("/admin/formations?year={$year}")->with('success', 'Session supprimée.');
    }

    /** The full list of registered employees; the new ones are told. */
    public function updateParticipants(Request $request, TrainingSession $session): RedirectResponse
    {
        abort_unless($session->status === 'planned', 403);
        $validated = $request->validate([
            'user_ids' => ['present', 'array', 'max:200'],
            'user_ids.*' => ['integer', 'distinct', User::existsInCompany()],
        ], [], ['user_ids' => 'participants', 'user_ids.*' => 'participant']);

        $added = DB::transaction(function () use ($session, $validated) {
            $existing = $session->participants()->pluck('user_id');
            $session->participants()->whereNotIn('user_id', $validated['user_ids'])->delete();
            $new = collect($validated['user_ids'])->diff($existing);
            foreach ($new as $id) {
                $session->participants()->create(['user_id' => $id]);
            }

            return $new;
        });

        foreach (User::active()->whereKey($added->all())->get() as $user) {
            $user->notify($this->notice($session, 'Vous êtes inscrit à la formation « :title » du :date.'));
        }

        return back()->with('success', 'Participants enregistrés.');
    }

    /**
     * The attendance sheet: who was there, for how many hours and, when the
     * training develops a skill, the level reached (goes to the skills matrix).
     */
    public function updateAttendance(Request $request, TrainingSession $session): RedirectResponse
    {
        abort_if($session->status === 'cancelled', 403);
        if ($session->starts_on->isAfter(today())) {
            return back()->with('error', 'La présence se note à partir du premier jour de la session.');
        }

        $validated = $request->validate([
            'attendance' => ['required', 'array', 'min:1'],
            'attendance.*.id' => ['required', 'integer', 'distinct', Rule::exists('training_participants', 'id')->where('training_session_id', $session->id)],
            'attendance.*.status' => ['required', Rule::in(['present', 'absent'])],
            'attendance.*.hours' => ['nullable', 'numeric', 'min:0', "max:{$session->hours}"],
            'attendance.*.level_after' => ['nullable', Rule::enum(SkillLevel::class)],
        ], [
            'attendance.*.status.in' => 'Indiquez présent ou absent pour chaque participant.',
            'attendance.*.hours.max' => 'Les heures suivies ne peuvent pas dépasser la durée de la session.',
        ], ['attendance' => 'feuille de présence', 'attendance.*.status' => 'présence', 'attendance.*.hours' => 'heures suivies', 'attendance.*.level_after' => 'niveau atteint']);

        DB::transaction(function () use ($request, $session, $validated) {
            $skill = $session->training->skill;
            $participants = $session->participants()->with('user')->get()->keyBy('id');

            foreach ($validated['attendance'] as $row) {
                $participant = $participants[$row['id']];
                $present = $row['status'] === 'present';
                // Nobody records their own level, HR included.
                $rated = $present && $skill && ! $participant->user->is($request->user()) && ($row['level_after'] ?? null);
                $level = $rated ? SkillLevel::from((int) $row['level_after']) : null;
                $participant->update([
                    'status' => $row['status'],
                    'hours' => $present ? ($row['hours'] ?? $session->hours) : 0,
                    'level_after' => $level,
                ]);
                if ($level) {
                    EmployeeSkill::assess($participant->user, $skill, $level, $request->user());
                }
            }
            $session->update(['status' => 'done']);
        });

        return back()->with('success', 'Présence enregistrée.');
    }

    /** The OFPPT / CSF refund file of a session: to file, filed, refunded or rejected. */
    public function updateRefund(Request $request, TrainingSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'refund_status' => ['required', Rule::in(array_keys(TrainingSession::REFUND_LABELS))],
            'refund_reference' => ['nullable', 'string', 'max:60'],
            'refund_expected' => ['nullable', 'numeric', 'min:0', "max:{$session->cost}"],
            'refund_filed_on' => ['nullable', 'required_if:refund_status,filed,refunded,rejected', 'date_format:Y-m-d'],
            'refund_received' => ['nullable', 'required_if:refund_status,refunded', 'numeric', 'min:0', "max:{$session->cost}"],
            'refund_received_on' => ['nullable', 'required_if:refund_status,refunded', 'date_format:Y-m-d', 'after_or_equal:refund_filed_on'],
        ], [
            'refund_expected.max' => 'Le remboursement ne peut pas dépasser le coût de la session.',
            'refund_received.max' => 'Le remboursement ne peut pas dépasser le coût de la session.',
        ], [
            'refund_status' => 'statut', 'refund_reference' => 'référence', 'refund_expected' => 'montant attendu',
            'refund_filed_on' => 'date de dépôt', 'refund_received' => 'montant reçu', 'refund_received_on' => 'date du remboursement',
        ]);

        if ($validated['refund_status'] !== 'refunded') {
            $validated['refund_received'] = null;
            $validated['refund_received_on'] = null;
        }
        $session->update($validated);

        return back()->with('success', 'Remboursement enregistré.');
    }

    /** « Formations »: the signed-in employee's sessions and skills, and their team's skills when they manage one. */
    public function mine(Request $request): Response
    {
        $user = $request->user();
        $team = $user->approvesRequests()
            ? User::active()->whereIn('manager_id', [$user->id, ...$user->delegatingManagerIds()])->whereKeyNot($user->id)->orderBy('name')->get()
            : collect();

        return Inertia::render('Trainings', [
            'trainings' => self::history($user),
            'skills' => self::skillsOf($user),
            'team' => $team->isEmpty() ? null : SkillController::matrix($team),
        ]);
    }

    /** @return list<array<string, mixed>> An employee's sessions, newest first (cancelled ones left out). */
    public static function history(User $user): array
    {
        return TrainingParticipant::with('session.training:id,title,provider')
            ->where('user_id', $user->id)
            ->get()
            ->reject(fn (TrainingParticipant $p) => $p->session->status === 'cancelled')
            ->sortByDesc(fn (TrainingParticipant $p) => $p->session->starts_on)
            ->values()
            ->map(fn (TrainingParticipant $p) => [
                'id' => $p->id,
                'title' => $p->session->training->title,
                'provider' => $p->session->training->provider,
                'starts_on' => $p->session->starts_on->toDateString(),
                'ends_on' => $p->session->ends_on->toDateString(),
                'location' => $p->session->location,
                'session_hours' => $p->session->hours,
                'status' => $p->status,
                'status_label' => TrainingParticipant::STATUS_LABELS[$p->status],
                'hours' => $p->hours,
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> An employee's skills, by name. */
    public static function skillsOf(User $user): array
    {
        return EmployeeSkill::with('skill:id,name')->where('user_id', $user->id)->get()
            ->sortBy('skill.name')->values()
            ->map(fn (EmployeeSkill $s) => ['name' => $s->skill->name, 'level' => $s->level->value, 'level_label' => $s->level->label(), 'assessed_on' => $s->assessed_on->toDateString()])
            ->all();
    }

    /**
     * Needs written by managers in the reviews of the plan's year and the year before.
     *
     * @return Collection<int, array{id: int, user_id: int, name: string, job_title: string|null, review_year: int, needs: string|null, training_id: int|null, training: string|null}>
     */
    private function needs(int $year): Collection
    {
        return Review::with(['user:id,name,job_title,deactivated_at', 'campaign:id,year', 'training:id,title,year'])
            ->whereHas('campaign', fn ($q) => $q->whereIn('year', [$year - 1, $year]))
            // The manager's part is submitted.
            ->whereIn('status', ['comment', 'hr', 'closed'])
            ->whereNotNull('training_needs')
            ->where('training_needs', '!=', '')
            ->get()
            ->filter(fn (Review $review) => $review->user?->isActive())
            ->sortBy([fn (Review $a, Review $b) => ($a->training_id !== null) <=> ($b->training_id !== null), fn (Review $a, Review $b) => $a->user->name <=> $b->user->name])
            ->values()
            ->map(fn (Review $review) => [
                'id' => $review->id,
                'user_id' => $review->user_id,
                'name' => $review->user->name,
                'job_title' => $review->user->job_title,
                'review_year' => $review->campaign->year,
                'needs' => $review->training_needs,
                'training_id' => $review->training_id,
                'training' => $review->training ? "{$review->training->title} ({$review->training->year})" : null,
            ]);
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @return array<string, float|int>
     */
    private function totals(Collection $trainings): array
    {
        $sessions = $trainings->flatMap->sessions->where('status', '!=', 'cancelled');
        $present = $sessions->flatMap->participants->where('status', 'present');

        return [
            'budget' => round($trainings->sum('budget'), 2),
            'cost' => round($sessions->sum('cost'), 2),
            'cost_done' => round($sessions->where('status', 'done')->sum('cost'), 2),
            'refund_expected' => round($sessions->whereIn('refund_status', ['to_file', 'filed'])->sum('refund_expected'), 2),
            'refund_received' => round($sessions->sum('refund_received'), 2),
            'refunds_to_file' => $sessions->where('refund_status', 'to_file')->count(),
            'people_trained' => $present->pluck('user_id')->unique()->count(),
            'active_people' => User::active()->count(),
            'hours' => round($present->sum('hours'), 1),
        ];
    }

    private function notice(TrainingSession $session, string $key): AppNotice
    {
        return new AppNotice($key, ['title' => $session->training->title, 'date' => $session->starts_on->format('d/m/Y')], '/formations');
    }

    private function notifyParticipants(TrainingSession $session, string $key): void
    {
        $session->participants()->with('user')->get()
            ->pluck('user')->filter(fn (?User $user) => $user?->isActive())
            ->each(fn (User $user) => $user->notify($this->notice($session, $key)));
    }

    /** @return array<string, mixed> */
    private function validateTraining(Request $request): array
    {
        return $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 5)],
            'title' => ['required', 'string', 'max:150'],
            'objective' => ['nullable', 'string', 'max:2000'],
            'provider' => ['nullable', 'string', 'max:150'],
            'skill_id' => ['nullable', 'integer', Skill::existsInCompany()],
            'budget' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ], [], ['year' => 'année', 'title' => 'intitulé', 'objective' => 'objectif', 'provider' => 'organisme', 'skill_id' => 'compétence', 'budget' => 'budget']);
    }

    /** @return array<string, mixed> */
    private function validateSession(Request $request, ?TrainingSession $session = null): array
    {
        // A session that took place stays done: only its details are corrected.
        $withStatus = $session !== null && $session->status !== 'done';

        return $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'hours' => ['required', 'numeric', 'min:0.5', 'max:2000'],
            'location' => ['nullable', 'string', 'max:150'],
            'trainer' => ['nullable', 'string', 'max:150'],
            'cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            ...($withStatus ? ['status' => ['required', Rule::in(['planned', 'cancelled'])]] : []),
        ], [], ['starts_on' => 'début', 'ends_on' => 'fin', 'hours' => 'durée', 'location' => 'lieu', 'trainer' => 'formateur', 'cost' => 'coût', 'status' => 'statut']);
    }
}
