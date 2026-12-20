@php
    /** Certificat de travail (art. 72 du Code du travail), DepartureController::certificate. */
    $c = $company;
    $e = $employee;
    $date = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y') : '';
    $who = trim(($e['civility'] ?? '') . ' ' . $e['name']);
    $suffix = match ($e['civility'] ?? null) { 'Madame' => 'e', 'Monsieur' => '', default => '(e)' };
    $companyLine = collect([
        $c['legal_form'] ? "{$c['name']}, {$c['legal_form']}" : $c['name'],
        "sise {$c['address']}, {$c['city']}",
        $c['rc'] ? "immatriculée au registre de commerce sous le n° {$c['rc']}" : null,
        $c['cnss_number'] ? "affiliée à la CNSS sous le n° {$c['cnss_number']}" : null,
    ])->filter()->implode(', ');
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => 'Certificat de travail'])
    <p>Nous soussignés, {{ $companyLine }}, certifions que&nbsp;:</p>

    <table class="facts">
        <tr><td class="label">Nom et prénom</td><td><strong>{{ $who }}</strong></td></tr>
        @if ($e['cin'])
            <tr><td class="label">CIN n°</td><td>{{ $e['cin'] }}</td></tr>
        @endif
        @if ($e['cnss_number'])
            <tr><td class="label">N° CNSS</td><td>{{ $e['cnss_number'] }}</td></tr>
        @endif
    </table>

    <p>a été employé{{ $suffix }} au sein de notre société du <strong>{{ $date($start) }}</strong> au <strong>{{ $date($end) }}</strong>{{ count($jobs) === 1 ? ', en qualité de ' . $jobs[0]['title'] : '' }}.</p>

    @if (count($jobs) > 1)
        <p>Postes occupés&nbsp;:</p>
        <table class="facts">
            @foreach ($jobs as $job)
                <tr><td class="label">{{ $job['from'] ? 'À partir du ' . $date($job['from']) : 'À l\'embauche' }}</td><td>{{ $job['title'] }}</td></tr>
            @endforeach
        </table>
    @endif

    <p>L'intéressé{{ $suffix }} nous quitte libre de tout engagement.</p>

    <p>Ce certificat est délivré pour servir et valoir ce que de droit.</p>

    <table class="sign">
        <tr>
            <td></td>
            <td>
                Fait à {{ $c['city'] }}, le {{ $date($issued_on) }}<br><br>
                <strong>{{ $c['signatory_name'] }}</strong><br>
                {{ $c['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
    </table>
@endcomponent
