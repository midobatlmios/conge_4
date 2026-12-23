@php
    /**
     * Planning of a week to post at the workplace (7.10), PlanningController::pdf:
     * the hours and the weekly rest of each employee. Away: never why.
     */
    $c = $company;
    $color = $c['brand_color'] ?? \App\Models\CompanySetting::DEFAULT_COLOR;
    $fills = ['amber' => '#fef3c7', 'sky' => '#e0f2fe', 'indigo' => '#e0e7ff', 'emerald' => '#d1fae5', 'rose' => '#ffe4e6', 'violet' => '#ede9fe', 'orange' => '#ffedd5', 'slate' => '#e2e8f0'];
    $sunday = $monday->copy()->addDays(6);
    $title = 'Planning du ' . $monday->translatedFormat($monday->isSameMonth($sunday) ? 'j' : 'j F') . ' au ' . $sunday->translatedFormat('j F Y');
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 1.2cm 1.2cm 1.6cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111; }
        .head { width: 100%; border-bottom: 2px solid {{ $color }}; padding-bottom: 6px; margin-bottom: 10px; }
        .head td { vertical-align: middle; }
        .logo { max-height: 40px; max-width: 140px; }
        h1 { font-size: 14pt; margin: 0; }
        .company { text-align: right; font-size: 9pt; color: #444; }
        h2 { font-size: 10.5pt; margin: 12px 0 4px; }
        table.week { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .week th, .week td { border: 1px solid #bbb; padding: 3px 4px; text-align: center; vertical-align: middle; }
        .week th { background: #f3f3f3; font-weight: bold; }
        .week .who { width: 19%; text-align: left; }
        .week tr { page-break-inside: avoid; }
        .hours { white-space: nowrap; }
        .rest { color: #555; font-style: italic; }
        .small { font-size: 7.5pt; color: #555; }
        .footer { position: fixed; bottom: -1.1cm; left: 0; right: 0; font-size: 7.5pt; color: #777; border-top: 1px solid #ddd; padding-top: 3px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                @if ($logo)
                    <img class="logo" src="{{ $logo }}" alt="">
                @endif
            </td>
            <td><h1>{{ $title }}</h1></td>
            <td class="company"><strong>{{ $c['name'] }}</strong><br>{{ collect([$c['address'], $c['city']])->filter()->implode(', ') }}</td>
        </tr>
    </table>

    @forelse ($groups as $group)
        @if (count($groups) > 1 || $group['name'])
            <h2>{{ $group['name'] ?? 'Sans équipe' }}</h2>
        @endif
        <table class="week">
            <thead>
                <tr>
                    <th class="who">Employé(e)</th>
                    @foreach ($days as $day)
                        <th>
                            {{ ucfirst(\Illuminate\Support\Carbon::parse($day['date'])->translatedFormat('l j')) }}
                            @if ($day['holiday'])
                                <br><span class="small">{{ $day['holiday'] }}</span>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($group['people'] as $person)
                    <tr>
                        <td class="who">
                            <strong>{{ $person['name'] }}</strong>
                            @if ($person['job_title'])
                                <br><span class="small">{{ $person['job_title'] }}</span>
                            @endif
                        </td>
                        @foreach ($person['days'] as $cell)
                            @if (! $cell['employed'])
                                <td>–</td>
                            @elseif ($cell['away'] === 'full')
                                <td class="rest">Absent(e)</td>
                            @elseif ($cell['shift'])
                                <td style="background: {{ $fills[$cell['shift']['color']] ?? '#fff' }}">
                                    @unless ($cell['usual'])
                                        <strong>{{ $cell['shift']['name'] }}</strong><br>
                                    @endunless
                                    <span class="hours">{{ $cell['shift']['hours'] }}</span>
                                    @if ($cell['away'])
                                        <br><span class="small">{{ $cell['away'] === 'morning_off' ? "l'après-midi" : 'le matin' }} seulement</span>
                                    @endif
                                </td>
                            @else
                                <td class="rest">{{ $cell['holiday'] ? 'Férié' : 'Repos' }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p>Personne à afficher cette semaine.</p>
    @endforelse

    <div class="footer">Édité le {{ now()->format('d/m/Y à H:i') }}. « Repos » : jour de repos de l'employé(e). Un horaire comme 22:00–06:00 se termine le lendemain.</div>
</body>
</html>
