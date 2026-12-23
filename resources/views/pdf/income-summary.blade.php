@php
    /**
     * A person's year of salary (7.4), TaxReturnController::summaryPdf: the figures of the validated payslips.
     *
     * @var \Illuminate\Support\Collection<int, \App\Models\Payslip> $payslips
     */
    $dh = fn ($v) => number_format((float) $v, 2, ',', ' ');
    $columns = [
        'Brut imposable' => fn ($f) => $f['gross'],
        'Cotisations' => fn ($f) => $f['cnss'] + $f['amo'] + ($f['deductible_benefits'] ?? 0),
        'Frais prof.' => fn ($f) => $f['professional_expenses'],
        'Net imposable' => fn ($f) => $f['taxable'],
        'IR retenu' => fn ($f) => $f['ir'],
        'Non imposable' => fn ($f) => $f['exempt_allowances'] ?? 0,
    ];
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => "Récapitulatif annuel {$year}"])
    <style>
        body { font-size: 9.5pt; line-height: 1.45; }
        h1 { margin: 22px 0 16px; }
        .amounts { font-size: 8.5pt; }
        .amounts th, .amounts td { padding: 4px 6px; }
        .amounts th.num { text-align: right; }
    </style>
    <table class="facts">
        <tr><td class="label">Salarié</td><td><strong>{{ $employee['name'] }}</strong></td></tr>
        <tr><td class="label">Matricule</td><td>{{ $employee['matricule'] ?? '—' }}</td></tr>
        <tr><td class="label">CIN</td><td>{{ $employee['cin'] ?? '—' }}</td></tr>
        <tr><td class="label">N° CNSS</td><td>{{ $employee['cnss_number'] ?? '—' }}</td></tr>
        <tr><td class="label">Emploi</td><td>{{ $employee['job_title'] ?? '—' }}</td></tr>
    </table>

    <table class="amounts">
        <tr>
            <th>Mois</th>
            @foreach ($columns as $label => $value)<th class="num">{{ $label }}</th>@endforeach
        </tr>
        @foreach ($payslips as $payslip)
            <tr>
                <td>{{ ucfirst($payslip->run->month->locale('fr')->translatedFormat('F')) }}</td>
                @foreach ($columns as $value)<td class="num">{{ $dh($value($payslip->figures)) }}</td>@endforeach
            </tr>
        @endforeach
        <tr class="total">
            <td>Total {{ $year }}</td>
            @foreach ($columns as $value)<td class="num">{{ $dh($payslips->sum(fn ($payslip) => $value($payslip->figures))) }}</td>@endforeach
        </tr>
    </table>

    <p class="small">
        Montants en dirhams, repris des {{ $payslips->count() }} bulletin(s) de paie validé(s) de l'année {{ $year }}.
        Net imposable&nbsp;: brut imposable moins les frais professionnels et les cotisations (CNSS, AMO, retraite et
        assurance complémentaires déductibles). Les remboursements de frais
        ne sont pas un revenu et n'y figurent pas. Établi le {{ now()->format('d/m/Y') }} par {{ $company['name'] ?? config('app.name') }}.
    </p>
@endcomponent
