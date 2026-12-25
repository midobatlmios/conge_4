@php /** @var \Illuminate\Support\Collection<int, \App\Models\ProcessingActivity> $activities */ @endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => 'Registre des traitements'])
    <style>
        body { font-size: 9pt; line-height: 1.4; }
        h1 { margin: 20px 0 8px; font-size: 15pt; }
        .card { width: 100%; border-collapse: collapse; page-break-inside: avoid; margin-top: 14px; }
        /* In the table, so a title never stays alone at the bottom of a page. */
        .card td.title { border: 0; padding: 0 0 5px; font-size: 11pt; font-weight: bold; }
        .card td { border: 1px solid #ddd; padding: 4px 7px; vertical-align: top; }
        .card td.label { width: 27%; background: #f5f5f5; color: #444; }
    </style>
    <p class="small">Loi n° 09-08. Données personnelles traitées par {{ $company['name'] ?? config('app.name') }}, au {{ now()->format('d/m/Y') }}.</p>
    @foreach ($activities as $activity)
        <table class="card">
            <tr><td class="title" colspan="2">{{ $loop->iteration }}. {{ $activity->name }}</td></tr>
            @foreach ([
                'Finalité' => $activity->purpose,
                'Base légale' => $activity->legal_basis,
                'Personnes concernées' => $activity->people,
                'Données' => $activity->data.($activity->isSensitive() ? ' (dont données sensibles)' : ''),
                'Destinataires' => $activity->recipientsText(),
                'Durée de conservation' => $activity->retentionText(),
                'Sécurité' => $activity->security,
                'Transferts hors du Maroc' => $activity->transfers ?: 'Non précisé',
                'CNDP' => $activity->cndp_number ? "Récépissé n° {$activity->cndp_number}" : ($activity->cndp_filed_on ? 'Demande du '.$activity->cndp_filed_on->format('d/m/Y') : 'À compléter'),
            ] as $label => $value)
                <tr><td class="label">{{ $label }}</td><td>{!! nl2br(e($value)) !!}</td></tr>
            @endforeach
        </table>
    @endforeach
@endcomponent
