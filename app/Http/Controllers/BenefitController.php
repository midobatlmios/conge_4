<?php

namespace App\Http\Controllers;

use App\Enums\BenefitBase;
use App\Enums\BenefitKind;
use App\Models\BenefitMembership;
use App\Models\BenefitPlan;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Support\PayrollRates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Retirement and health insurance (roadmap 7.8): the company's plans with
 * their rates, and who belongs to them. Admin and RH change them (for
 * memberships, never their own, as for contracts); Paie reads.
 */
class BenefitController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Benefits', [
            'plans' => BenefitPlan::with('memberships.user:id,name,deactivated_at')->orderByRaw('ended_on is not null')->orderBy('kind')->orderBy('name')->get()
                ->map(fn (BenefitPlan $plan) => $plan->present() + [
                    'members' => $plan->memberships
                        ->sortBy(fn (BenefitMembership $membership) => [$membership->ends_on !== null, mb_strtolower($membership->user->name)])
                        ->map(fn (BenefitMembership $membership) => [
                            'id' => $membership->id,
                            'user_id' => $membership->user_id,
                            'name' => $membership->user->name,
                            'member_number' => $membership->member_number,
                            'starts_on' => $membership->starts_on->toDateString(),
                            'ends_on' => $membership->ends_on?->toDateString(),
                            'over' => $membership->ends_on !== null && $membership->ends_on->lt(today()),
                        ])->values(),
                ]),
            'people' => User::active()->whereKeyNot($request->user()->id)->orderBy('name')->get(['id', 'name']),
            'kinds' => BenefitKind::options(),
            'bases' => BenefitBase::options(),
            'ceiling' => (float) PayrollRates::get('cnss_ceiling', today()->year),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        BenefitPlan::create($this->validatePlan($request));

        return back()->with('success', 'Régime ajouté.');
    }

    /** New rates apply to payslips calculated from now on. */
    public function update(Request $request, BenefitPlan $plan): RedirectResponse
    {
        $plan->update($this->validatePlan($request, $plan));

        return back()->with('success', 'Régime enregistré : les bulletins calculés à partir de maintenant en tiennent compte.');
    }

    /** The contract with the fund or insurer ends: so do the memberships. */
    public function end(Request $request, BenefitPlan $plan): RedirectResponse
    {
        $validated = $request->validate(['ended_on' => ['required', 'date_format:Y-m-d']], [], ['ended_on' => 'date de fin']);
        if ($plan->memberships()->whereDate('starts_on', '>', $validated['ended_on'])->exists()) {
            throw ValidationException::withMessages(['ended_on' => __('Une adhésion commence après cette date.')]);
        }

        DB::transaction(function () use ($plan, $validated) {
            $plan->update($validated);
            $plan->memberships()->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>', $validated['ended_on']))
                ->update(['ends_on' => $validated['ended_on']]);
        });

        return back()->with('success', 'Régime clos : ses adhésions prennent fin à cette date.');
    }

    /** Only a plan nobody ever belonged to: the others are ended. */
    public function destroy(BenefitPlan $plan): RedirectResponse
    {
        if ($plan->memberships()->exists()) {
            throw ValidationException::withMessages(['plan' => __('Ce régime a des adhérents : mettez-y fin plutôt que de le supprimer.')]);
        }
        $plan->delete();

        return back()->with('success', 'Régime supprimé.');
    }

    /** Several employees join on the same day. */
    public function join(Request $request, BenefitPlan $plan): RedirectResponse
    {
        abort_if($plan->ended_on !== null, 422, 'Ce régime est clos.');
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct', User::existsInCompany()->whereNull('deactivated_at'), Rule::notIn([$request->user()->id])],
            'starts_on' => ['required', 'date_format:Y-m-d'],
        ], [
            'user_ids.required' => __('Choisissez au moins un employé.'),
            'user_ids.*.not_in' => __('Vous ne pouvez pas enregistrer votre propre adhésion.'),
        ], ['user_ids.*' => 'employé', 'starts_on' => "date d'adhésion"]);

        DB::transaction(function () use ($request, $plan, $validated) {
            foreach (User::findMany($validated['user_ids']) as $user) {
                $this->refuseOverlap($plan->id, $user, $validated['starts_on'], null, 'user_ids');
                $plan->memberships()->create(['user_id' => $user->id, 'starts_on' => $validated['starts_on']]);
                PersonalDataAccess::record($request->user(), $user, 'benefit', "Adhésion : {$plan->name}");
            }
        });

        return back()->with('success', 'Adhésions enregistrées.');
    }

    /** The member's number, the dates: an end date stops the contributions after its month. */
    public function updateMembership(Request $request, BenefitMembership $membership): RedirectResponse
    {
        abort_if($membership->user_id === $request->user()->id, 403);
        $validated = $request->validate([
            'member_number' => ['nullable', 'string', 'max:60'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [], ['member_number' => "numéro d'adhérent", 'starts_on' => "date d'adhésion", 'ends_on' => 'date de fin']);
        $limit = $membership->plan->ended_on?->toDateString();
        if ($limit !== null && (blank($validated['ends_on'] ?? null) || $validated['ends_on'] > $limit)) {
            throw ValidationException::withMessages(['ends_on' => __('Le régime a pris fin le :date.', ['date' => $membership->plan->ended_on->format('d/m/Y')])]);
        }
        $this->refuseOverlap($membership->benefit_plan_id, $membership->user, $validated['starts_on'], $validated['ends_on'] ?? null, 'starts_on', $membership->id);

        $membership->update($validated);
        PersonalDataAccess::record($request->user(), $membership->user, 'benefit', "Modification : {$membership->plan->name}");

        return back()->with('success', 'Adhésion enregistrée.');
    }

    /** An input mistake; someone who leaves the plan gets an end date instead. */
    public function destroyMembership(Request $request, BenefitMembership $membership): RedirectResponse
    {
        abort_if($membership->user_id === $request->user()->id, 403);
        $membership->delete();
        PersonalDataAccess::record($request->user(), $membership->user, 'benefit', "Suppression : {$membership->plan->name}");

        return back()->with('success', 'Adhésion supprimée.');
    }

    private function refuseOverlap(int $planId, User $user, string $from, ?string $to, string $field, ?int $except = null): void
    {
        if ($user->benefitMemberships()->where('benefit_plan_id', $planId)->overlapping($from, $to)->when($except, fn ($query) => $query->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages([$field => __(':name adhère déjà à ce régime à cette période.', ['name' => $user->name])]);
        }
    }

    /** @return array<string, mixed> */
    private function validatePlan(Request $request, ?BenefitPlan $plan = null): array
    {
        // Percentages far above any real plan are typing mistakes; a fixed amount is in DH.
        $share = ['required', 'numeric', 'min:0', $request->input('base') === BenefitBase::Fixed->value ? 'max:100000' : 'max:50'];

        return $request->validate([
            'kind' => ['required', Rule::enum(BenefitKind::class)],
            'name' => ['required', 'string', 'max:80', BenefitPlan::uniqueInCompany('name')->ignore($plan)],
            'contract_number' => ['nullable', 'string', 'max:60'],
            'base' => ['required', Rule::enum(BenefitBase::class)],
            'employee_share' => $share,
            'employer_share' => $share,
            'deductible' => ['required', 'boolean'],
        ], [], [
            'kind' => 'type', 'name' => 'nom', 'contract_number' => 'numéro de contrat', 'base' => 'base de calcul',
            'employee_share' => 'part salariale', 'employer_share' => 'part patronale', 'deductible' => 'déductible',
        ]);
    }
}
