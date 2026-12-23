{{-- Who the disciplinary paper is about, and its case number (7.5). --}}
<table class="facts">
    <tr><td class="label">Employé(e)</td><td><strong>{{ trim(($employee['civility'] ?? '') . ' ' . $employee['name']) }}</strong></td></tr>
    @if ($employee['matricule'])
        <tr><td class="label">Matricule</td><td>{{ $employee['matricule'] }}</td></tr>
    @endif
    @if ($employee['job_title'])
        <tr><td class="label">Poste</td><td>{{ $employee['job_title'] }}</td></tr>
    @endif
    <tr><td class="label">Référence</td><td>{{ $case->number }}</td></tr>
</table>
