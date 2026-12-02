@php
    /** @var \App\Models\Invoice $invoice */
    /** @var array $issuer  config('billing.issuer') */
    $customer = $invoice->customer ?? ['name' => $invoice->company_name];
    $day = fn ($date) => $date->format('d/m/Y');
    $dh = fn (int $amount) => number_format($amount, 0, ',', ' ') . ' DH';
    $line = fn (array $who) => collect([
        $who['address'] ?? null,
        $who['city'] ?? null,
    ])->filter()->implode(', ');
    $customerIds = collect([
        ($customer['ice'] ?? null) ? "ICE {$customer['ice']}" : null,
        ($customer['rc'] ?? null) ? "RC {$customer['rc']}" : null,
        ($customer['if_number'] ?? null) ? "IF {$customer['if_number']}" : null,
    ])->filter()->implode(' · ');

    $description = match ($invoice->kind) {
        \App\Models\Invoice::MONTH => 'Abonnement mensuel — ' . $invoice->period_start->locale('fr')->translatedFormat('F Y'),
        \App\Models\Invoice::YEAR => 'Abonnement annuel — du ' . $day($invoice->period_start) . ' au ' . $day($invoice->period_end),
        default => 'Complément annuel : employés ajoutés — du ' . $day($invoice->period_start) . ' au ' . $day($invoice->period_end),
    };
    $quantity = $invoice->months > 1
        ? "{$invoice->employees} employé(s) actif(s) × {$invoice->months} mois"
        : "{$invoice->employees} employé(s) actif(s)";
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Facture {{ $invoice->number }}</title>
    <style>
        @page { margin: 2cm 2cm 2.4cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; line-height: 1.5; color: #111; }
        .head { width: 100%; }
        .head td { vertical-align: top; width: 50%; }
        .issuer strong { font-size: 13pt; }
        .muted { color: #555; }
        h1 { font-size: 20pt; margin: 0; text-align: right; letter-spacing: 1px; }
        .meta { text-align: right; margin-top: 6px; }
        .customer { margin-top: 30px; margin-left: 55%; border: 1px solid #ccc; padding: 10px 12px; }
        .customer .label { font-size: 8pt; text-transform: uppercase; color: #777; letter-spacing: 1px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 34px; }
        .lines th { text-align: left; font-size: 8.5pt; text-transform: uppercase; color: #555; border-bottom: 2px solid #111; padding: 6px 4px; }
        .lines td { border-bottom: 1px solid #ddd; padding: 8px 4px; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .total td { border-bottom: none; font-weight: bold; font-size: 12pt; padding-top: 12px; }
        .terms { margin-top: 30px; }
        .footer { position: fixed; bottom: -1.5cm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #777; border-top: 1px solid #ddd; padding-top: 4px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td class="issuer">
                <strong>{{ $issuer['name'] }}</strong><br>
                @if ($line($issuer))
                    <span class="muted">{{ $line($issuer) }}</span><br>
                @endif
                @if ($issuer['ice'])
                    <span class="muted">ICE {{ $issuer['ice'] }}</span><br>
                @endif
                @if ($issuer['email'])
                    <span class="muted">{{ $issuer['email'] }}</span>
                @endif
            </td>
            <td>
                <h1>FACTURE</h1>
                <div class="meta">
                    N° <strong>{{ $invoice->number }}</strong><br>
                    Date : {{ $day($invoice->issued_on) }}<br>
                    Échéance : {{ $day($invoice->due_on) }}
                </div>
            </td>
        </tr>
    </table>

    <div class="customer">
        <div class="label">Facturé à</div>
        <strong>{{ $customer['legal_form'] ?? null ? "{$customer['name']}, {$customer['legal_form']}" : $customer['name'] }}</strong><br>
        @if ($line($customer))
            {{ $line($customer) }}<br>
        @endif
        @if ($customerIds)
            <span class="muted">{{ $customerIds }}</span>
        @endif
    </div>

    <table class="lines">
        <thead>
            <tr>
                <th>Désignation</th>
                <th>Quantité</th>
                <th class="num">Prix unitaire</th>
                <th class="num">Montant</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $description }}</td>
                <td>{{ $quantity }}</td>
                <td class="num">{{ $dh($invoice->unit_price) }} / employé / mois</td>
                <td class="num">{{ $dh($invoice->amount) }}</td>
            </tr>
            <tr class="total">
                <td colspan="3" class="num">Total à payer</td>
                <td class="num">{{ $dh($invoice->amount) }}</td>
            </tr>
        </tbody>
    </table>

    <p class="terms muted">
        Payable au plus tard le {{ $day($invoice->due_on) }}. Montants en dirhams.
        {{ match ($invoice->kind) {
            \App\Models\Invoice::MONTH => 'Employés actifs : comptes ouverts au moins un jour du mois.',
            \App\Models\Invoice::YEAR => 'Employés actifs : comptes ouverts le premier jour de l’année.',
            default => 'Employés au-delà de ceux déjà facturés pour l’année, pour les mois restants.',
        } }}
    </p>

    <div class="footer">{{ $issuer['name'] }} · Facture {{ $invoice->number }}</div>
</body>
</html>
