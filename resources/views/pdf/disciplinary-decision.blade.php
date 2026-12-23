@php
    /** Décision de sanction (art. 37 et 63 du Code du travail), DisciplinaryController::decisionPdf. */
    use App\Enums\HearingOutcome;
    use App\Enums\Sanction;
    $date = fn ($day) => $day?->format('d/m/Y');
    $who = trim(($employee['civility'] ?? '') . ' ' . $employee['name']);
    $days = $case->suspensionDays();
    $rank = [2 => 'deuxième ', 3 => 'troisième '][$case->reprimand_rank] ?? '';
    $title = match ($case->sanction) {
        Sanction::Warning => 'Avertissement',
        Sanction::Reprimand => ucfirst($rank . 'blâme'),
        Sanction::Suspension => 'Mise à pied disciplinaire',
    };
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => $title])
    @include('pdf.partials.disciplinary-recipient')

    <p>{{ $employee['civility'] ?? 'Madame, Monsieur' }},</p>

    <p>Les faits suivants, datés du {{ $date($case->facts_on) }}, vous sont reprochés&nbsp;:</p>

    <p>{!! nl2br(e($case->facts)) !!}</p>

    @if ($case->hearing_outcome === HearingOutcome::Held)
        <p>Vous avez été entendu(e) à ce sujet le {{ $date($case->hearing_held_on) }}{{ $case->staff_representative ? ", en présence de {$case->staff_representative}" : '' }}.</p>
    @endif

    <p><strong>Motifs de la décision</strong></p>
    <p>{!! nl2br(e($case->grounds)) !!}</p>

    <p>
        En conséquence, et en application de l'article 37 du Code du travail, nous vous notifions
        @if ($case->sanction === Sanction::Warning)
            un <strong>avertissement</strong>.
        @elseif ($case->sanction === Sanction::Reprimand)
            un <strong>{{ $rank }}blâme</strong>.
        @else
            une <strong>mise à pied de {{ $days }} jour{{ $days > 1 ? 's' : '' }}</strong>, {{ $days > 1 ? "du {$date($case->suspension_from)} au {$date($case->suspension_to)} inclus" : "le {$date($case->suspension_from)}" }}. Votre contrat de travail est suspendu pendant cette période, qui n'est pas rémunérée.
        @endif
    </p>

    <p>Cette sanction est versée à votre dossier. De nouveaux faits pourraient entraîner une sanction plus lourde (article 38 du Code du travail).</p>

    <table class="sign">
        <tr>
            <td>
                Décision remise en main propre<br>
                le ........................<br>
                <strong>{{ $who }}</strong>
                <div class="stamp"></div>
                <span class="small">Signature de l'employé(e), pour réception</span>
            </td>
            <td>
                Fait à {{ $company['city'] }}, le {{ $date($case->decided_on) }}<br><br>
                <strong>{{ $company['signatory_name'] }}</strong><br>
                {{ $company['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
    </table>
@endcomponent
