<?php

namespace App\Http\Controllers;

use App\Enums\EquipmentCondition;
use App\Enums\EquipmentKind;
use App\Models\ChecklistTask;
use App\Models\CompanySetting;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\PersonalDataAccess;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Equipment (roadmap 7.6), role:admin,rh routes: the company's items, handing
 * them to an employee and taking them back, each with a PDF to sign. The last
 * return ticks the « matériel » task of the departure checklist.
 */
class EquipmentController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Equipment', [
            'items' => EquipmentItem::with('current.handover.user:id,name,deactivated_at')->orderBy('kind')->orderBy('name')->get()->map->present(),
            'people' => User::active()->orderBy('name')->get(['id', 'name']),
            'kinds' => EquipmentKind::options(),
            'conditions' => EquipmentCondition::options(),
            'employee' => $request->integer('employe') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        EquipmentItem::create($this->validateItem($request));

        return back()->with('success', 'Matériel ajouté.');
    }

    public function update(Request $request, EquipmentItem $item): RedirectResponse
    {
        $item->update($this->validateItem($request, $item));

        return back()->with('success', 'Matériel enregistré.');
    }

    /** Sold, broken, replaced: out of the stock, its history kept. */
    public function retire(Request $request, EquipmentItem $item): RedirectResponse
    {
        $this->refuseWhenOut($item);
        $validated = $request->validate(['retired_reason' => ['nullable', 'string', 'max:200']], [], ['retired_reason' => 'motif']);
        $item->update(['retired_on' => today(), 'retired_reason' => $validated['retired_reason'] ?? null]);

        return back()->with('success', 'Matériel sorti du parc.');
    }

    /** Back in stock (found again, retired by mistake). */
    public function restore(EquipmentItem $item): RedirectResponse
    {
        $item->update(['retired_on' => null, 'retired_reason' => null]);

        return back()->with('success', 'Matériel remis dans le parc.');
    }

    /** Only an item never handed out: the others keep their history and are retired. */
    public function destroy(EquipmentItem $item): RedirectResponse
    {
        if ($item->assignments()->exists()) {
            throw ValidationException::withMessages(['item' => __('Ce matériel a déjà été remis à un employé : sortez-le du parc plutôt que de le supprimer.')]);
        }
        $item->delete();

        return back()->with('success', 'Matériel supprimé.');
    }

    /** Hands one or more items to an employee: one paper to sign for all. */
    public function handOver(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', User::existsInCompany()->whereNull('deactivated_at')],
            'handed_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct', EquipmentItem::existsInCompany()],
            'items.*.condition' => ['required', Rule::enum(EquipmentCondition::class)->except([EquipmentCondition::Lost])],
        ], ['items.required' => 'Choisissez au moins un matériel.'], ['user_id' => 'employé', 'handed_on' => 'date de remise', 'notes' => 'remarques', 'items.*.condition' => 'état']);

        DB::transaction(function () use ($request, $validated) {
            // Locked, so two people cannot hand out the same item at once.
            $items = EquipmentItem::whereKey(array_column($validated['items'], 'id'))->lockForUpdate()->get()->keyBy('id');
            $handover = EquipmentHandover::create([
                'user_id' => $validated['user_id'], 'handed_on' => $validated['handed_on'],
                'notes' => $validated['notes'] ?? null, 'handed_by' => $request->user()->id,
            ]);
            foreach ($validated['items'] as $line) {
                $item = $items[$line['id']];
                if ($item->retired_on !== null || $item->current()->exists()) {
                    throw ValidationException::withMessages(['items' => __(":item n'est pas disponible.", ['item' => $item->label()])]);
                }
                $handover->assignments()->create(['equipment_item_id' => $item->id, 'condition_out' => $line['condition']]);
            }
        });

        return back()->with('success', 'Remise enregistrée : imprimez le bon et faites-le signer.');
    }

    /** One item comes back, or is declared lost. */
    public function takeBack(Request $request, EquipmentAssignment $assignment): RedirectResponse
    {
        if ($assignment->returned_on !== null) {
            throw ValidationException::withMessages(['returned_on' => __('Ce matériel est déjà rendu.')]);
        }

        $validated = $request->validate([
            'returned_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$assignment->handover->handed_on->toDateString()],
            'condition_in' => ['required', Rule::enum(EquipmentCondition::class)],
            'return_notes' => ['nullable', 'string', 'max:500'],
        ], [], ['returned_on' => 'date de retour', 'condition_in' => 'état', 'return_notes' => 'remarques']);

        DB::transaction(function () use ($request, $assignment, $validated) {
            $assignment->update($validated + ['returned_to' => $request->user()->id]);
            if ($assignment->condition_in === EquipmentCondition::Lost) {
                $assignment->item->update(['retired_on' => $assignment->returned_on, 'retired_reason' => EquipmentCondition::Lost->label()]);
            }
            $this->tickDeparture($assignment->handover->user, $request->user());
        });

        return back()->with('success', $assignment->condition_in === EquipmentCondition::Lost ? 'Matériel déclaré perdu et sorti du parc.' : 'Retour enregistré.');
    }

    /** Entered by mistake: the return is undone, or the whole handover removed while nothing came back. */
    public function destroyHandover(EquipmentHandover $handover): RedirectResponse
    {
        if ($handover->assignments()->whereNotNull('returned_on')->exists()) {
            throw ValidationException::withMessages(['handover' => __('Une partie de ce matériel est déjà rendue : la remise reste dans l\'historique.')]);
        }
        DB::transaction(function () use ($handover) {
            $handover->assignments()->delete();
            $handover->delete();
        });

        return back()->with('success', 'Remise supprimée.');
    }

    /** Bon de remise: every item of the handover, to sign. */
    public function handoverPdf(Request $request, EquipmentHandover $handover): HttpResponse
    {
        return $this->pdf($request, $handover, returned: false);
    }

    /** Bon de restitution: what came back from this handover. */
    public function returnPdf(Request $request, EquipmentHandover $handover): HttpResponse
    {
        abort_unless($handover->assignments()->whereNotNull('returned_on')->exists(), 404);

        return $this->pdf($request, $handover, returned: true);
    }

    /** An internal receipt: printed even while some company details are missing. */
    private function pdf(Request $request, EquipmentHandover $handover, bool $returned): HttpResponse
    {
        $company = CompanySetting::current();
        $user = $handover->user;
        PersonalDataAccess::record($request->user(), $user, 'equipment_file', $returned ? 'Bon de restitution' : 'Bon de remise');

        return Pdf::loadView('pdf.equipment-handover', [
            'company' => $company->only(CompanySetting::FIELDS),
            'logo' => $company->logoDataUri(),
            'returned' => $returned,
            'handover' => $handover,
            'lines' => $handover->assignments()->with('item')->when($returned, fn ($query) => $query->whereNotNull('returned_on'))->get(),
            'employee' => [
                'civility' => $user->profile?->gender?->title(),
                'name' => $user->name,
                'matricule' => $user->matricule,
                'job_title' => $user->job_title,
            ],
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)
            ->stream(($returned ? 'restitution-materiel-' : 'remise-materiel-').str($user->name)->slug().'.pdf');
    }

    /** Nothing left with the employee: the open departure checklist's equipment task is done. */
    private function tickDeparture(User $employee, User $by): void
    {
        if (EquipmentAssignment::heldBy($employee)->exists()) {
            return;
        }

        ChecklistTask::where('tied_to', ChecklistTask::EQUIPMENT)->whereNull('done_at')
            ->whereHas('checklist', fn ($checklist) => $checklist->where('user_id', $employee->id)->whereNull('completed_at'))
            ->with('checklist')->get()
            ->each(function (ChecklistTask $task) use ($by) {
                $task->update(['done_at' => now(), 'done_by' => $by->id]);
                $task->checklist->refreshCompletion();
            });
    }

    private function refuseWhenOut(EquipmentItem $item): void
    {
        if ($item->current()->exists()) {
            throw ValidationException::withMessages(['item' => __('Ce matériel est chez un employé : enregistrez d\'abord son retour.')]);
        }
    }

    /** @return array<string, mixed> */
    private function validateItem(Request $request, ?EquipmentItem $item = null): array
    {
        return $request->validate([
            'kind' => ['required', Rule::enum(EquipmentKind::class)],
            'name' => ['required', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100', EquipmentItem::uniqueInCompany('reference')->where('kind', $request->input('kind'))->ignore($item)],
            'purchased_on' => ['nullable', 'date'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['reference.unique' => 'Un matériel de ce type porte déjà ce numéro.'], [
            'kind' => 'type', 'name' => 'désignation', 'reference' => 'numéro', 'purchased_on' => "date d'achat", 'value' => 'valeur', 'notes' => 'remarques',
        ]);
    }
}
