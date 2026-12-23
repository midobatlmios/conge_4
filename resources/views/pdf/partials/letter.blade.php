{{-- Shared page for departure, disciplinary and equipment documents (7.1c, 7.5, 7.6): company header, title, body slot, signature, footer. --}}
@php
    $c = $company;
    $color = $c['brand_color'] ?? \App\Models\CompanySetting::DEFAULT_COLOR;
    $contact = collect([$c['phone'] ? "Tél. : {$c['phone']}" : null, $c['email']])->filter()->implode(' · ');
    $footer = collect([
        $c['name'],
        $c['ice'] ? "ICE {$c['ice']}" : null,
        $c['rc'] ? "RC {$c['rc']}" : null,
        $c['if_number'] ? "IF {$c['if_number']}" : null,
        $c['cnss_number'] ? "CNSS {$c['cnss_number']}" : null,
    ])->filter()->implode(' · ');
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 2.2cm 2.2cm 2.6cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; line-height: 1.6; color: #111; }
        .head { width: 100%; border-bottom: 2px solid {{ $color }}; padding-bottom: 10px; }
        .head td { vertical-align: middle; }
        .logo { max-height: 70px; max-width: 180px; }
        .company { text-align: right; font-size: 9pt; line-height: 1.4; color: #444; }
        .company strong { font-size: 11pt; color: #111; }
        h1 { text-align: center; font-size: 17pt; letter-spacing: 1px; text-transform: uppercase; margin: 36px 0 26px; }
        p { text-align: justify; margin: 0 0 14px; }
        .facts { margin: 6px 0 18px 20px; }
        .facts td { padding: 2px 12px 2px 0; }
        .facts td.label { color: #555; }
        .amounts { width: 100%; border-collapse: collapse; margin: 8px 0 18px; font-size: 10pt; }
        .amounts th, .amounts td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
        .amounts th { background: #f3f3f3; }
        .amounts td.num { text-align: right; white-space: nowrap; }
        .amounts tr.total td { font-weight: bold; background: #f9f9f9; }
        .sign { margin-top: 30px; width: 100%; }
        .sign td { vertical-align: top; width: 50%; }
        .stamp { height: 80px; }
        .small { font-size: 9pt; color: #555; }
        .footer { position: fixed; bottom: -1.6cm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #777; border-top: 1px solid #ddd; padding-top: 4px; }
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
            <td class="company">
                <strong>{{ $c['name'] }}</strong><br>
                {{ collect([$c['address'], $c['city']])->filter()->implode(', ') }}<br>
                {{ $contact }}
            </td>
        </tr>
    </table>

    <h1>{{ $title }}</h1>

    {{ $slot }}

    <div class="footer">{{ $footer }}</div>
</body>
</html>
