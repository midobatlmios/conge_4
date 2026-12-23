@php
    /** Convocation à l'entretien (art. 62 du Code du travail), DisciplinaryController::convocationPdf. */
    $date = fn ($day) => $day?->format('d/m/Y');
    $who = trim(($employee['civility'] ?? '') . ' ' . $employee['name']);
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => 'Convocation à un entretien'])
    @include('pdf.partials.disciplinary-recipient')

    <p>{{ $employee['civility'] ?? 'Madame, Monsieur' }},</p>

    <p>Nous avons constaté le {{ $date($case->noticed_on) }} des faits, datés du {{ $date($case->facts_on) }}, qui peuvent donner lieu à une sanction disciplinaire&nbsp;:</p>

    <p>{!! nl2br(e($case->facts)) !!}</p>

    <p>Nous vous convoquons à un entretien pour que vous puissiez vous défendre et être entendu(e), conformément à l'article 62 du Code du travail&nbsp;:</p>

    <table class="facts">
        <tr><td class="label">Date et heure</td><td><strong>{{ $case->hearing_at->format('d/m/Y') }} à {{ $case->hearing_at->format('H:i') }}</strong></td></tr>
        <tr><td class="label">Lieu</td><td><strong>{{ $case->hearing_place }}</strong></td></tr>
    </table>

    <p>L'entretien a lieu en présence du délégué des salariés ou du représentant syndical dans l'entreprise que vous choisissez vous-même.</p>

    <table class="sign">
        <tr>
            <td>
                Reçue en main propre le ........................<br><br>
                <strong>{{ $who }}</strong>
                <div class="stamp"></div>
                <span class="small">Signature de l'employé(e)</span>
            </td>
            <td>
                Fait à {{ $company['city'] }}, le {{ $date($case->convoked_on) }}<br><br>
                <strong>{{ $company['signatory_name'] }}</strong><br>
                {{ $company['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
    </table>
@endcomponent
