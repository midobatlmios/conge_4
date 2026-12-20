# One-click local start of the whole platform (double-click start.bat in the project folder).
#
# 1. Starts XAMPP's MySQL if it is not running, and waits until it answers.
# 2. Builds the public demo company (demo.localhost) the first time, if it is missing.
# 3. Starts the queue worker, the scheduler (daily jobs: reminders, invoices,
#    closed accounts, demo rebuild) and the app, which serves every address:
#    public site and sign-up, platform administration, every company.
# 4. Opens the public site and the platform administration in the browser.
#
# For this run only (the .env file is not changed):
# - DB_HOST=::1: XAMPP's MySQL is reached over IPv6, because another MySQL
#   server on this machine holds 127.0.0.1:3306.
# - MAIL_MAILER=log: e-mails (sign-up links, reminders, invitations) go to
#   storage/logs/laravel.log instead of the real SMTP server.
#
# Closing this window (or Ctrl+C) stops the app, the queue worker and the
# scheduler. MySQL keeps running; stop it from the XAMPP control panel.

param([switch]$NoBrowser)  # -NoBrowser: start without opening the browser

$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $PSScriptRoot
$xampp = 'C:\xampp'
$site = 'http://localhost:8000'
$platform = 'http://admin.localhost:8000'

function Test-Port([string]$address, [int]$port) {
    $client = New-Object System.Net.Sockets.TcpClient([System.Net.Sockets.AddressFamily]::InterNetworkV6)
    try {
        $connect = $client.BeginConnect($address, $port, $null, $null)
        return $connect.AsyncWaitHandle.WaitOne(500) -and $client.Connected
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Stop-WithMessage([string]$message) {
    Write-Host ''
    Write-Host $message -ForegroundColor Red
    exit 1
}

Set-Location $project
Write-Host 'Conge_4 - local start of the platform' -ForegroundColor Cyan
Write-Host ''

if (Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue) {
    Stop-WithMessage 'Port 8000 is already in use: the platform may already be running in another window. Close it, then run start.bat again.'
}

$env:DB_HOST = '::1'
$env:MAIL_MAILER = 'log'

# 1. MySQL (XAMPP)
$mysqld = Join-Path $xampp 'mysql\bin\mysqld.exe'
if (-not (Test-Path $mysqld)) {
    Stop-WithMessage "XAMPP MySQL not found at $mysqld."
}
if (Test-Port '::1' 3306) {
    Write-Host '[1/4] MySQL is already running.'
} else {
    Write-Host '[1/4] Starting MySQL (XAMPP)...'
    # Detached and hidden: it keeps running after this window closes, like the XAMPP panel's Start.
    Start-Process -FilePath $mysqld -ArgumentList "--defaults-file=$xampp\mysql\bin\my.ini", '--standalone' -WorkingDirectory $xampp -WindowStyle Hidden
    $ready = $false
    for ($i = 0; $i -lt 60; $i++) {
        if (Test-Port '::1' 3306) { $ready = $true; break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $ready) {
        Stop-WithMessage 'MySQL did not start within 30 seconds. Try starting it from the XAMPP control panel, then run start.bat again.'
    }
    Write-Host '      MySQL is ready.'
}

# 2. Public demo company ("Essayer la demo" on the public site)
$hasDemo = (php artisan tinker --execute="echo App\Models\Company::where('status', 'demo')->exists() ? 'yes' : 'no';" 2>$null | Select-Object -Last 1)
if ($hasDemo -eq 'yes') {
    Write-Host '[2/4] Public demo is there (rebuilt every night by the scheduler).'
} else {
    Write-Host '[2/4] Building the public demo (first time only, about a minute)...'
    php artisan demo:refresh 2>$null | Select-Object -Last 1
}

# 3. Queue worker, scheduler, app
Write-Host '[3/4] Starting the queue worker, the scheduler and the app...'
$workers = @(
    (Start-Process -FilePath 'php' -ArgumentList 'artisan', 'queue:listen', '--tries=1', '--quiet' -NoNewWindow -PassThru),
    (Start-Process -FilePath 'php' -ArgumentList 'artisan', 'schedule:work' -NoNewWindow -PassThru -RedirectStandardOutput (Join-Path $project 'storage\logs\schedule.log'))
)

try {
    # 4. Open the browser once the app answers (in the background, so the server can start).
    $opener = if ($NoBrowser) { $null } else { Start-Job -ScriptBlock {
        param($urls)
        for ($i = 0; $i -lt 60; $i++) {
            $client = New-Object System.Net.Sockets.TcpClient
            try {
                $client.Connect('127.0.0.1', 8000)
                foreach ($url in $urls) { Start-Process $url }
                return
            } catch {
                Start-Sleep -Milliseconds 500
            } finally {
                $client.Close()
            }
        }
    } -ArgumentList @(, @($site, $platform)) }

    Write-Host '[4/4] The platform is up:'
    Write-Host ''
    Write-Host "  Public site, pricing, sign-up   $site   (sign-up: $site/creer-mon-espace)"
    Write-Host "  Public demo                     http://demo.localhost:8000"
    Write-Host "  Platform administration         $platform   (admin@plateforme-demo.test / demo-plateforme)"
    Write-Host '  Each company                    http://{slug}.localhost:8000   e.g. http://atlas.localhost:8000'
    Write-Host '                                  (company accounts: password "password")'
    Write-Host ''
    Write-Host 'Accounts: "Conge_4 - Comptes de test" in the vault.' -ForegroundColor Green
    Write-Host 'E-mails (sign-up links, reminders) are written to storage\logs\laravel.log, not sent.' -ForegroundColor Green
    Write-Host 'Daily jobs run on time while this window is open (log: storage\logs\schedule.log).' -ForegroundColor Green
    Write-Host 'Close this window or press Ctrl+C to stop.' -ForegroundColor Yellow
    Write-Host ''

    php artisan serve --port=8000
} finally {
    if ($opener) { Remove-Job $opener -Force -ErrorAction SilentlyContinue }
    foreach ($worker in $workers) {
        if ($worker -and -not $worker.HasExited) { Stop-Process -Id $worker.Id -Force -ErrorAction SilentlyContinue }
    }
}
