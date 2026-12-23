@php
    /** Bon de remise ou de restitution de matériel (7.6), EquipmentController::pdf. */
    $date = fn ($day) => $day?->format('d/m/Y');
    $who = trim(($employee['civility'] ?? '') . ' ' . $employee['name']);
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => $returned ? 'Restitution de matériel' : 'Remise de matériel'])
    <table class="facts">
        <tr><td class="label">Employé(e)</td><td><strong>{{ $who }}</strong></td></tr>
        @if ($employee['matricule'])
            <tr><td class="label">Matricule</td><td>{{ $employee['matricule'] }}</td></tr>
        @endif
        @if ($employee['job_title'])
            <tr><td class="label">Poste</td><td>{{ $employee['job_title'] }}</td></tr>
        @endif
        <tr><td class="label">Remis le</td><td>{{ $date($handover->handed_on) }}</td></tr>
    </table>

    <table class="amounts">
        <thead>
            <tr>
                <th>Type</th><th>Désignation</th><th>Numéro</th><th>{{ $returned ? 'État au départ' : 'État' }}</th>
                @if ($returned)
                    <th>Rendu le</th><th>État au retour</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line->item->kind->label() }}</td>
                    <td>{{ $line->item->name }}</td>
                    <td>{{ $line->item->reference }}</td>
                    <td>{{ $line->condition_out->label() }}</td>
                    @if ($returned)
                        <td>{{ $date($line->returned_on) }}</td>
                        <td>{{ $line->condition_in->label() }}{{ $line->return_notes ? " ({$line->return_notes})" : '' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($returned)
        <p>L'entreprise reconnaît avoir repris le matériel ci-dessus dans l'état indiqué.</p>
    @else
        @if ($handover->notes)
            <p>{!! nl2br(e($handover->notes)) !!}</p>
        @endif
        <p>L'employé(e) reconnaît avoir reçu ce matériel, propriété de l'entreprise, dans l'état indiqué. Il ou elle s'engage à en prendre soin, à l'utiliser pour son travail, à signaler sans délai toute perte, tout vol ou toute panne, et à le rendre à la demande de l'entreprise et au plus tard le jour de son départ.</p>
    @endif

    <table class="sign">
        <tr>
            <td>
                <strong>{{ $who }}</strong>
                <div class="stamp"></div>
                <span class="small">Date et signature de l'employé(e)</span>
            </td>
            <td>
                Fait {{ $company['city'] ? "à {$company['city']}, " : '' }}le {{ $date($returned ? $lines->max('returned_on') : $handover->handed_on) }}<br><br>
                <strong>{{ $company['signatory_name'] }}</strong><br>
                {{ $company['signatory_title'] }}
                <div class="stamp"></div>
                <span class="small">Cachet et signature</span>
            </td>
        </tr>
    </table>
@endcomponent
