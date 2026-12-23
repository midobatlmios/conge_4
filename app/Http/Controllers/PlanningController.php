<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Demande;
use App\Models\Department;
use App\Models\ShiftChange;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkTeam;
use App\Services\PlanningBoard;
use App\Services\PlanningNotices;
use App\Services\WorkingTimeChecks;
use App\Services\WorkPlanning;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The planning of a week (roadmap 7.10). Everyone sees their own days and
 * those of the people they work with; HR and managers change the days of
 * the people they are in charge of, never their own (ShiftChange::allowedFor()).
 */
class PlanningController extends Controller
{
    public function __construct(private readonly PlanningBoard $board, private readonly WorkPlanning $planning) {}

    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $monday = $this->monday($request);
        $visible = $this->board->visibleTo($viewer, $monday);
        $canChange = $visible->contains(ShiftChange::allowedFor($viewer));

        return Inertia::render('Planning', [
            'week' => $monday->toDateString(),
            'days' => $this->board->days($monday),
            'groups' => $this->board->week($this->filtered($request, $visible, $monday), $monday, $viewer),
            'mine' => $this->board->next($viewer),
            'filters' => [
                'team' => $this->text($request, 'equipe'),
                'department' => $request->integer('departement') ?: null,
            ],
            'teams' => $viewer->canViewHr() ? WorkTeam::orderBy('name')->get(['id', 'name']) : [],
            'departments' => $viewer->canViewHr() ? Department::orderBy('name')->get(['id', 'name']) : [],
            // Hours to choose from when changing someone's day.
            'shifts' => $canChange ? WorkShift::orderBy('starts_at')->orderBy('name')->get()->map->present() : [],
            'can_change' => $canChange,
            'changes_from' => $viewer->isHr() ? null : today()->toDateString(),
        ]);
    }

    /** The same week on paper, to post at the workplace. */
    public function pdf(Request $request): HttpResponse
    {
        $viewer = $request->user();
        $monday = $this->monday($request);
        $company = CompanySetting::current();
        $people = $this->filtered($request, $this->board->visibleTo($viewer, $monday), $monday);

        return Pdf::loadView('pdf.planning', [
            'company' => $company->only(CompanySetting::FIELDS),
            'logo' => $company->logoDataUri(),
            'monday' => $monday,
            'days' => $this->board->days($monday),
            'groups' => $this->board->week($people, $monday, $viewer),
        ])->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true)
            ->stream("planning-{$monday->toDateString()}.pdf");
    }

    /** Other hours, a day off, or a shift on a day off, for one person and one day. */
    public function store(Request $request, PlanningNotices $notices): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', User::existsInCompany()->whereNull('deactivated_at')],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->addYear()->toDateString()],
            'work_shift_id' => ['nullable', 'integer', WorkShift::existsInCompany()],
            'extra' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:200'],
        ], [], ['user_id' => 'employé', 'date' => 'jour', 'work_shift_id' => 'horaire', 'reason' => 'motif']);

        $person = User::findOrFail($validated['user_id']);
        $day = Carbon::parse($validated['date']);
        $this->mayChange($request->user(), $person, $day);

        $usual = $this->planning->unchanged($day, $person->id, $person->site_id);
        $shift = isset($validated['work_shift_id']) ? WorkShift::findOrFail($validated['work_shift_id']) : null;
        $this->refuseOverlap($person, $day, $shift);

        $change = $person->shiftChanges()->whereDate('date', $day)->first();
        if ($shift === null ? $usual->shift === null : $shift->times()->sameHours($usual->shift)) {
            $change?->delete(); // what was planned anyway
        } else {
            ($change ?? new ShiftChange(['user_id' => $person->id, 'date' => $day->toDateString()]))->fill([
                'work_shift_id' => $shift?->id,
                'shift' => $shift?->snapshot(),
                // On top of the usual week only when that day was off.
                'extra' => $shift !== null && $usual->shift === null && ($validated['extra'] ?? false),
                'reason' => $validated['reason'] ?? null,
                'created_by' => $request->user()->id,
            ])->save();
        }
        $notices->day($person, $day->toDateString(), $request->user(), $this->planning);

        return back()->with('success', 'Planning modifié.');
    }

    /** Back to the usual hours that day. */
    public function destroy(Request $request, ShiftChange $change, PlanningNotices $notices): RedirectResponse
    {
        $this->mayChange($request->user(), $change->user, $change->date);
        $change->delete();
        $notices->day($change->user, $change->date->toDateString(), $request->user(), $this->planning);

        return back()->with('success', "Retour à l'horaire habituel.");
    }

    private function mayChange(User $viewer, User $person, Carbon $day): void
    {
        abort_unless(ShiftChange::allowedFor($viewer)($person), 403);

        if ($day->lt(today()) && ! $viewer->isHr()) {
            throw ValidationException::withMessages(['date' => __('Un jour passé ne se change que par le service RH.')]);
        }
        if (Demande::where('user_id', $person->id)->awayBetween($day->toDateString(), $day->toDateString())->exists()) {
            throw ValidationException::withMessages(['date' => __(':name est en congé ce jour-là.', ['name' => $person->name])]);
        }
    }

    /** A night that ends at 06:00 cannot be followed by a shift at 05:00. */
    private function refuseOverlap(User $person, Carbon $day, ?WorkShift $shift): void
    {
        $times = $shift?->times();
        $before = $this->planning->dayOf($person, $day->copy()->subDay())->shift;
        $after = $this->planning->dayOf($person, $day->copy()->addDay())->shift;

        if ($times !== null && (WorkingTimeChecks::overlap([$before, $times, null]) || WorkingTimeChecks::overlap([$times, $after, null]))) {
            throw ValidationException::withMessages(['work_shift_id' => __('Cet horaire en chevauche un autre, la veille ou le lendemain.')]);
        }
    }

    /** @param Collection<int, User> $people */
    private function filtered(Request $request, Collection $people, Carbon $monday): Collection
    {
        $team = $this->text($request, 'equipe');
        if (! $request->user()->canViewHr()) {
            return $people;
        }

        return $people
            ->when($request->integer('departement'), fn (Collection $all, int $id) => $all->where('department_id', $id))
            ->when($team !== null, fn (Collection $all) => $all->filter(fn (User $person) => $this->board->teamInWeek($person, $monday) === (ctype_digit($team) ? (int) $team : null)))
            ->values();
    }

    /** A value of the address, when there is one and it is a plain text (not ?equipe[]=1). */
    private function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** The Monday of the requested week (any of its days), this week's by default. */
    private function monday(Request $request): Carbon
    {
        $value = $this->text($request, 'semaine') ?? '';
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? Carbon::parse($value) : today();

        return $day->startOfWeek(Carbon::MONDAY)->startOfDay();
    }
}
