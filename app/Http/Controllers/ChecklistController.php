<?php

namespace App\Http\Controllers;

use App\Enums\ChecklistKind;
use App\Enums\ChecklistOwner;
use App\Models\Checklist;
use App\Models\ChecklistTask;
use App\Models\ChecklistTemplateItem;
use App\Models\Departure;
use App\Models\EquipmentAssignment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Arrival and departure checklists (roadmap 7.1a). HR keeps the company's
 * template and starts a checklist from the employee file (role:admin,rh
 * routes); each task's owner ticks it (checked on the task); Admin, RH and
 * Paie see the open ones on « Arrivées et départs ».
 */
class ChecklistController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        return Inertia::render('Admin/Lifecycle', [
            'checklists' => self::load(Checklist::open())->get()->map(fn (Checklist $checklist) => $checklist->present($viewer)),
            'departures' => Departure::with('user:id,name,job_title')
                ->where('last_day', '>=', today()->subDays(60))
                ->orderBy('last_day')
                ->get()
                ->map->summary(),
            'template' => collect(ChecklistKind::cases())->mapWithKeys(fn (ChecklistKind $kind) => [
                $kind->value => ChecklistTemplateItem::forKind($kind)->map->present(),
            ]),
            'kinds' => ChecklistKind::options(),
            'owners' => ChecklistOwner::options(),
            'people' => User::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Checklists with what present() reads.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Checklist>|\Illuminate\Database\Eloquent\Relations\HasMany<Checklist, User>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Checklist>|\Illuminate\Database\Eloquent\Relations\HasMany<Checklist, User>
     */
    public static function load($query)
    {
        return $query->with(['user:id,name,manager_id', 'user.manager:id,name', 'tasks.ownerUser:id,name', 'tasks.doer:id,name'])->orderBy('reference_date');
    }

    public function storeItem(Request $request): RedirectResponse
    {
        ChecklistTemplateItem::forKind(ChecklistKind::Arrival); // the defaults first, for a new company
        ChecklistTemplateItem::create($this->validateItem($request, withKind: true));

        return back()->with('success', 'Tâche ajoutée au modèle.');
    }

    public function updateItem(Request $request, ChecklistTemplateItem $item): RedirectResponse
    {
        $item->update($this->validateItem($request));

        return back()->with('success', 'Tâche du modèle enregistrée.');
    }

    public function destroyItem(ChecklistTemplateItem $item): RedirectResponse
    {
        $item->delete();

        return back()->with('success', 'Tâche retirée du modèle.');
    }

    /** Starts an arrival or departure checklist for an employee from the template. */
    public function start(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(ChecklistKind::class)],
            'reference_date' => ['required', 'date'],
        ], [], ['kind' => 'type de liste', 'reference_date' => 'date de référence']);

        $kind = ChecklistKind::from($validated['kind']);
        self::startFor($user, $kind, $validated['reference_date'], $request->user());

        return back()->with('success', 'Liste créée.');
    }

    /**
     * Copies the template into a new checklist, unless one of that kind is still open.
     *
     * @throws ValidationException
     */
    public static function startFor(User $user, ChecklistKind $kind, string $referenceDate, User $by): Checklist
    {
        if ($user->checklists()->open()->where('kind', $kind)->exists()) {
            throw ValidationException::withMessages(['kind' => "Une liste « {$kind->label()} » est déjà en cours pour cet employé."]);
        }

        return DB::transaction(function () use ($user, $kind, $referenceDate, $by) {
            $reference = Carbon::parse($referenceDate);
            $checklist = Checklist::create(['user_id' => $user->id, 'kind' => $kind, 'reference_date' => $reference->toDateString(), 'started_by' => $by->id]);

            foreach (ChecklistTemplateItem::forKind($kind) as $item) {
                $checklist->tasks()->create([
                    'title' => $item->title,
                    'owner' => $item->owner,
                    'owner_user_id' => $item->owner === ChecklistOwner::Person ? $item->owner_user_id : null,
                    'tied_to' => $item->tied_to,
                    'due_on' => $reference->copy()->addDays($item->due_days)->toDateString(),
                ]);
            }

            // Equipment is out but the company's template has no task for it (7.6): add one.
            if ($kind === ChecklistKind::Departure
                && ! $checklist->tasks()->where('tied_to', ChecklistTask::EQUIPMENT)->exists()
                && EquipmentAssignment::heldBy($user)->exists()) {
                $checklist->tasks()->create([
                    'title' => 'Récupérer le matériel', 'owner' => ChecklistOwner::Hr,
                    'tied_to' => ChecklistTask::EQUIPMENT, 'due_on' => $reference->toDateString(),
                ]);
            }

            return $checklist;
        });
    }

    public function destroy(Request $request, Checklist $checklist): RedirectResponse
    {
        abort_if($checklist->user_id === $request->user()->id, 403);
        $checklist->delete();

        return back()->with('success', 'Liste supprimée.');
    }

    /** The owner (or HR) ticks a task done, or unticks it. */
    public function toggle(Request $request, ChecklistTask $task): RedirectResponse
    {
        abort_unless($task->canBeTickedBy($request->user()), 403);

        if ($out = $task->equipmentOut()) {
            throw ValidationException::withMessages(['task' => __('Matériel à rendre avant de cocher cette tâche : :items.', ['items' => implode(', ', $out)])]);
        }

        DB::transaction(function () use ($request, $task) {
            $task->done_at === null
                ? $task->update(['done_at' => now(), 'done_by' => $request->user()->id])
                : $task->update(['done_at' => null, 'done_by' => null]);
            $task->checklist->refreshCompletion();
        });

        return back();
    }

    /** @return array<string, mixed> */
    private function validateItem(Request $request, bool $withKind = false): array
    {
        $validated = $request->validate([
            ...($withKind ? ['kind' => ['required', Rule::enum(ChecklistKind::class)]] : []),
            'title' => ['required', 'string', 'max:150'],
            'owner' => ['required', Rule::enum(ChecklistOwner::class)],
            'owner_user_id' => ['nullable', 'required_if:owner,person', 'integer', User::existsInCompany()],
            'due_days' => ['required', 'integer', 'between:-365,365'],
        ], [], ['title' => 'tâche', 'owner' => 'responsable de la tâche', 'owner_user_id' => 'personne désignée', 'due_days' => 'délai']);

        if ($validated['owner'] !== ChecklistOwner::Person->value) {
            $validated['owner_user_id'] = null;
        }

        return $validated;
    }
}
