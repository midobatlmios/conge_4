@php
    /** Procès-verbal d'audition (art. 62 du Code du travail), DisciplinaryController::minutesPdf. */
    use App\Enums\HearingOutcome;
    $date = fn ($day) => $day?->format('d/m/Y');
    $who = trim(($employee['civility'] ?? '') . ' ' . $employee['name']);
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => "Procès-verbal d'audition"])
    @include('pdf.partials.disciplinary-recipient')

    <p>Établi en application de l'article 62 du Code du travail, au sujet des faits datés du {{ $date($case->facts_on) }} et constatés le {{ $date($case->noticed_on) }}&nbsp;:</p>

    <p>{!! nl2br(e($case->facts)) !!}</p>

    @if ($case->hearing_outcome === HearingOutcome::Held)
        <p>
            L'employé(e) a été entendu(e) le <strong>{{ $date($case->hearing_held_on) }}</strong>{{ $case->hearing_place ? ', ' . $case->hearing_place : '' }},
            {{ $case->staff_representative ? "en présence de {$case->staff_representative}, délégué des salariés ou représentant syndical choisi par l'employé(e)." : "sans délégué des salariés ni représentant syndical." }}
        </p>
        <p><strong>Explications de l'employé(e)</strong></p>
        <p>{!! nl2br(e($case->minutes)) !!}</p>
    @elseif ($case->hearing_outcome === HearingOutcome::Absent)
        <p>Convoqué(e) {{ $case->convoked_on ? 'le ' . $date($case->convoked_on) : '' }} à un entretien fixé au {{ $date($case->hearing_at ?? $case->hearing_held_on) }}, l'employé(e) ne s'est pas présenté(e).</p>
    @else
        <p>Le {{ $date($case->hearing_held_on) }}, la procédure n'a pas pu être poursuivie, l'une des parties ayant refusé de l'entreprendre ou de la poursuivre.</p>
    @endif

    @if ($case->hearing_outcome !== HearingOutcome::Held && $case->minutes)
        <p>{!! nl2br(e($case->minutes)) !!}</p>
    @endif
    @if ($case->inspector_on)
        <p>L'inspecteur du travail a été saisi le {{ $date($case->inspector_on) }}.</p>
    @endif

    <p>Une copie du présent procès-verbal est remise à l'employé(e).</p>

    <table class="sign">
        <tr>
            <td>
                <strong>{{ $who }}</strong><br>
                <span class="small">Copie reçue le ........................</span>
                <div class="stamp"></div>
                <span class="small">Signature de l'employé(e)</span>
            </td>
            <td>
                Fait à {{ $company['city'] }}, le {{ $date($case->hearing_held_on) }}<br>
                <strong>{{ $company['signatory_name'] }}</strong><br>
                {{ $company['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
        @if ($case->staff_representative)
            <tr>
                <td>
                    <strong>{{ $case->staff_representative }}</strong>
                    <div class="stamp"></div>
                    <span class="small">Signature du délégué ou représentant</span>
                </td>
                <td></td>
            </tr>
        @endif
    </table>
@endcomponent
