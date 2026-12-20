@php
    /** Reçu pour solde de tout compte (art. 73 à 76 du Code du travail), DepartureController::receipt. */
    $c = $company;
    $e = $employee;
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y') : '';
    $money = fn (float $amount) => number_format($amount, 2, ',', ' ') . ' DH';
    $who = trim(($e['civility'] ?? '') . ' ' . $e['name']);
    $suffix = match ($e['civility'] ?? null) { 'Madame' => 'e', 'Monsieur' => '', default => '(e)' };
    $identity = collect([
        $e['cin'] ? "titulaire de la CIN n° {$e['cin']}" : null,
        $e['cnss_number'] ? "immatriculé{$suffix} à la CNSS sous le n° {$e['cnss_number']}" : null,
    ])->filter()->map(fn ($part) => ', ' . $part)->implode('');
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => 'Reçu pour solde de tout compte'])
    {{-- A little tighter than a letter, so the table and both signatures fit on one page. --}}
    <style>
        body { font-size: 10pt; line-height: 1.45; }
        h1 { margin: 22px 0 16px; }
        .stamp { height: 55px; }
        .amounts th, .amounts td { padding: 4px 6px; }
        .sign { margin-top: 14px; }
        p { margin-bottom: 10px; }
    </style>
    <p>
        Je soussigné{{ $suffix }}, <strong>{{ $who }}</strong>{{ $identity }},
        reconnais avoir reçu de la société {{ $c['name'] }}, sise {{ $c['address'] }}, {{ $c['city'] }}, la somme brute de
        <strong>{{ $money($total) }}</strong> ({{ $total_words }}), pour solde de tout compte, en paiement des salaires,
        indemnités et accessoires dus au titre de l'exécution et de la cessation de mon contrat de travail
        ({{ mb_strtolower($reason) }}, dernier jour travaillé le {{ $date($last_day) }}).
    </p>

    <p>Cette somme se décompose comme suit&nbsp;:</p>

    <table class="amounts">
        <tr><th style="width: 34%">Élément</th><th>Détail du calcul</th><th style="width: 18%; text-align: right; white-space: nowrap">Montant brut</th></tr>
        @foreach ($lines as $line)
            <tr><td>{{ $line['label'] }}</td><td>{{ $line['basis'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td colspan="2">Total</td><td class="num">{{ $money($total) }}</td></tr>
    </table>

    <p class="small">
        Montants bruts, avant les retenues sociales et fiscales de la paie. Conformément à l'article 74 du Code du
        travail, le présent reçu peut être dénoncé dans les soixante jours suivant sa signature. Il est établi en deux
        exemplaires, dont l'un est remis au salarié.
    </p>

    <table class="sign">
        <tr>
            <td>
                Fait à {{ $c['city'] }}, le {{ $date($issued_on) }}<br><br>
                <strong>Le salarié</strong><br>
                <span class="small">Mention manuscrite «&nbsp;Pour solde de tout compte&nbsp;», date et signature</span>
                <div class="stamp"></div>
            </td>
            <td>
                <br><br>
                <strong>Pour l'employeur : {{ $c['signatory_name'] }}</strong><br>
                {{ $c['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
    </table>
@endcomponent
