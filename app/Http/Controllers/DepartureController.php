<?php

namespace App\Http\Controllers;

use App\Enums\ChecklistKind;
use App\Enums\DepartureReason;
use App\Models\CompanySetting;
use App\Models\Departure;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\FinalSettlement;
use App\Support\FrenchNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Departures (roadmap 7.1b, 7.1c): HR records one from the employee file
 * (role:admin,rh routes, an account they may manage, never their own), which
 * computes the final settlement and starts the departure checklist. HR
 * adjusts the amounts, then locks them; the certificat de travail and the
 * reçu pour solde de tout compte are PDFs (Admin, RH and Paie).
 */
class DepartureController extends Controller
{
    public function __construct(private FinalSettlement $settlement) {}

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canManageAccount($user) && ! $user->is($request->user()), 403);

        if ($user->isLastAdmin()) {
            return back()->withErrors(['reason' => 'Impossible : c\'est le dernier administrateur actif.']);
        }
        if ($user->departures()->whereDate('last_day', '>=', today())->exists()) {
            return back()->withErrors(['reason' => 'Un départ est déjà enregistré pour cet employé.']);
        }

        $validated = $this->validated($request);

        DB::transaction(function () use ($request, $user, $validated) {
            $departure = Departure::create($validated + ['user_id' => $user->id, 'created_by' => $request->user()->id]);
            $departure->settlement = $this->settlement->compute($departure);
            $departure->save();

            if (! $user->checklists()->open()->where('kind', ChecklistKind::Departure)->exists()) {
                ChecklistController::startFor($user, ChecklistKind::Departure, $departure->last_day->toDateString(), $request->user());
            }

            PersonalDataAccess::record($request->user(), $user, 'departure', "Départ enregistré : {$departure->reason->label()}");
        });

        return back()->with('success', 'Départ enregistré : solde de tout compte calculé et liste de départ créée.');
    }

    /** Changing the reason or the dates recomputes the settlement (amounts typed by hand are lost). */
    public function update(Request $request, Departure $departure): RedirectResponse
    {
        $this->authorizeChange($request, $departure);
        $departure->fill($this->validated($request));

        DB::transaction(function () use ($request, $departure) {
            $departure->settlement = $this->settlement->compute($departure);
            $departure->save();
            $departure->user->checklists()->open()->where('kind', ChecklistKind::Departure)->first()?->moveTo($departure->last_day->toDateString());
            PersonalDataAccess::record($request->user(), $departure->user, 'departure', 'Départ modifié');
        });

        return back()->with('success', 'Départ modifié ; solde de tout compte recalculé.');
    }

    /** HR's amounts and the label of the "other sums" line. */
    public function updateSettlement(Request $request, Departure $departure): RedirectResponse
    {
        $this->authorizeChange($request, $departure);
        $validated = $request->validate([
            'amounts' => ['required', 'array'],
            'amounts.*' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'other_label' => ['nullable', 'string', 'max:120'],
        ], [], ['amounts.*' => 'montant', 'other_label' => 'libellé']);

        $settlement = $departure->settlement;
        foreach ($settlement['lines'] as &$line) {
            if (array_key_exists($line['key'], $validated['amounts'])) {
                $line['amount'] = round((float) $validated['amounts'][$line['key']], 2);
            }
            if ($line['key'] === 'other' && filled($validated['other_label'] ?? null)) {
                $line['label'] = $validated['other_label'];
            }
        }
        unset($line);
        $departure->settlement = $settlement;
        $departure->save();
        PersonalDataAccess::record($request->user(), $departure->user, 'departure', 'Solde de tout compte ajusté');

        return back()->with('success', 'Montants enregistrés.');
    }

    public function recalculate(Request $request, Departure $departure): RedirectResponse
    {
        $this->authorizeChange($request, $departure);
        $departure->settlement = $this->settlement->compute($departure);
        $departure->save();

        return back()->with('success', 'Solde de tout compte recalculé.');
    }

    public function lock(Request $request, Departure $departure): RedirectResponse
    {
        $this->authorizeChange($request, $departure);
        $departure->forceFill(['settlement_locked_at' => now(), 'settlement_locked_by' => $request->user()->id])->save();
        PersonalDataAccess::record($request->user(), $departure->user, 'departure', 'Solde de tout compte arrêté : '.number_format($departure->total(), 2, ',', ' ').' DH');

        return back()->with('success', 'Solde de tout compte arrêté : le reçu peut être imprimé.');
    }

    /** Back to adjustable, before the receipt is signed (a mistake found). */
    public function unlock(Request $request, Departure $departure): RedirectResponse
    {
        abort_unless($request->user()->canManageAccount($departure->user) && $departure->user_id !== $request->user()->id, 403);
        $departure->forceFill(['settlement_locked_at' => null, 'settlement_locked_by' => null])->save();
        PersonalDataAccess::record($request->user(), $departure->user, 'departure', 'Solde de tout compte rouvert');

        return back()->with('success', 'Solde de tout compte rouvert.');
    }

    /** An input mistake or an employee who stays: removes the departure and its open checklist. */
    public function destroy(Request $request, Departure $departure): RedirectResponse
    {
        $this->authorizeChange($request, $departure);
        $user = $departure->user;

        DB::transaction(function () use ($request, $departure, $user) {
            $user->checklists()->open()->where('kind', ChecklistKind::Departure)->delete();
            $departure->delete();
            PersonalDataAccess::record($request->user(), $user, 'departure', 'Départ supprimé');
        });

        return back()->with('success', $user->isActive() ? 'Départ supprimé.' : 'Départ supprimé. Le compte reste désactivé : réactivez-le si besoin.');
    }

    /** Certificat de travail (art. 72): dates of entry and exit, jobs held. */
    public function certificate(Request $request, Departure $departure): HttpResponse
    {
        $user = $departure->user;
        PersonalDataAccess::record($request->user(), $user, 'departure_pdf', 'Certificat de travail');
        $company = CompanySetting::current();
        $missing = $company->missingRequired();
        abort_if($missing !== [], 422, 'À compléter dans « Entreprise » : '.implode(', ', $missing).'.');

        // Jobs held: the one at hiring, then each change of title (career history).
        $changes = $user->careerChanges()->reorder('effective_date')->whereNotNull('job_title')->get();
        $initial = $changes->first()?->previous_job_title ?? $user->contracts->last()?->job_title ?? ($changes->isEmpty() ? $user->job_title : null);
        $jobs = collect(filled($initial) ? [['title' => $initial, 'from' => null]] : [])
            ->concat($changes->map(fn ($change) => ['title' => $change->job_title, 'from' => $change->effective_date->toDateString()]));

        return $this->pdf('pdf.work-certificate', [
            'company' => $company->only(CompanySetting::FIELDS),
            'employee' => $this->employee($user),
            'start' => ($user->hire_date ?? $user->contracts->last()?->start_date)?->toDateString(),
            'end' => $departure->last_day->toDateString(),
            'jobs' => $jobs->all(),
            'issued_on' => today()->toDateString(),
        ], 'certificat-de-travail-'.str($user->name)->slug().'.pdf');
    }

    /** Reçu pour solde de tout compte (art. 73–76), once the settlement is locked. */
    public function receipt(Request $request, Departure $departure): HttpResponse
    {
        abort_unless($departure->isLocked(), 404);
        $user = $departure->user;
        PersonalDataAccess::record($request->user(), $user, 'departure_pdf', 'Reçu pour solde de tout compte');
        $total = $departure->total();

        return $this->pdf('pdf.settlement-receipt', [
            'company' => CompanySetting::current()->only(CompanySetting::FIELDS),
            'employee' => $this->employee($user),
            'lines' => array_values(array_filter($departure->settlement['lines'], fn (array $line) => $line['amount'] > 0)),
            'total' => $total,
            'total_words' => FrenchNumber::dirhams($total),
            'reason' => $departure->reason->label(),
            'last_day' => $departure->last_day->toDateString(),
            'issued_on' => today()->toDateString(),
        ], 'solde-de-tout-compte-'.str($user->name)->slug().'.pdf');
    }

    /** @return array<string, mixed> */
    private function employee(User $user): array
    {
        return [
            'civility' => $user->profile?->gender?->title(),
            'name' => $user->name,
            'cin' => $user->profile?->cin,
            'cnss_number' => $user->profile?->cnss_number,
            'matricule' => $user->matricule,
        ];
    }

    /** @param array<string, mixed> $data */
    private function pdf(string $view, array $data, string $fileName): HttpResponse
    {
        return Pdf::loadView($view, $data + ['logo' => CompanySetting::current()->logoDataUri()])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->stream($fileName);
    }

    private function authorizeChange(Request $request, Departure $departure): void
    {
        abort_unless($request->user()->canManageAccount($departure->user) && $departure->user_id !== $request->user()->id, 403);

        if ($departure->isLocked()) {
            throw ValidationException::withMessages(['settlement' => 'Le solde de tout compte est arrêté : rouvrez-le pour le modifier.']);
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::enum(DepartureReason::class)],
            'notified_on' => ['required', 'date'],
            'last_day' => ['required', 'date', 'after_or_equal:notified_on'],
            'notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notice_worked' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'reason' => 'motif', 'notified_on' => 'date de notification', 'last_day' => 'dernier jour',
            'notice_days' => 'préavis', 'notice_worked' => 'préavis effectué', 'notes' => 'remarques',
        ]);

        $hasNotice = DepartureReason::from($validated['reason'])->hasNotice();

        return [
            ...$validated,
            'notice_days' => $hasNotice ? (int) ($validated['notice_days'] ?? 0) : 0,
            'notice_worked' => $hasNotice ? (bool) ($validated['notice_worked'] ?? true) : true,
        ];
    }
}
