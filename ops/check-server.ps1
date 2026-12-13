# IETI SEVS - check the shared server from the CLIENT device.
# Run ops\check-server.bat (this file is called by it).

$ErrorActionPreference = 'SilentlyContinue'

$opsDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$urlFile = Join-Path $opsDir 'server-url.txt'
$defaultUrl = 'http://192.168.100.2:8000'

$serverUrl = $defaultUrl
if (Test-Path $urlFile) {
    foreach ($line in Get-Content $urlFile) {
        $line = $line.Trim()
        if ($line -ne '' -and -not $line.StartsWith('#') -and -not $line.StartsWith(';')) {
            $serverUrl = $line
            break
        }
    }
}

if ($serverUrl -notmatch '^https?://') { $serverUrl = "http://$serverUrl" }
$serverUrl = $serverUrl.TrimEnd('/')
if ($serverUrl.ToLower().EndsWith('/login')) {
    $serverUrl = $serverUrl.Substring(0, $serverUrl.Length - 6)
}

$uri = [Uri]$serverUrl
$hostName = $uri.Host
$port = if ($uri.Port -gt 0) { $uri.Port } else { 80 }

Write-Host ''
Write-Host 'IETI SEVS server check' -ForegroundColor Cyan
Write-Host "Server address: $serverUrl"
Write-Host ''

# 1. Is anything accepting connections on the server port?
$tcpOk = (Test-NetConnection $hostName -Port $port -InformationLevel Quiet -WarningAction SilentlyContinue)

if ($tcpOk) {
    Write-Host "Port $port is OPEN on $hostName." -ForegroundColor Green

    $healthUrl = "$serverUrl/up"
    try {
        $response = Invoke-WebRequest -Uri $healthUrl -UseBasicParsing -TimeoutSec 5
        Write-Host "The server answered /up with HTTP $($response.StatusCode)." -ForegroundColor Green
        Write-Host 'Everything looks good. Run "IETI SEVS (Connect to Host)" to open the app.'
    } catch {
        Write-Host "The port is open but /up did not answer as expected." -ForegroundColor Yellow
        Write-Host 'The server may still be starting. Wait a few seconds and run this check again.'
    }

    exit 0
}

# 2. Port closed. Is the host device on the network at all?
$pingOk = Test-Connection -ComputerName $hostName -Count 2 -Quiet

if ($pingOk) {
    Write-Host "PROBLEM: $hostName is on the network, but port $port is closed." -ForegroundColor Red
    Write-Host ''
    Write-Host 'On the HOST device, do these in order:'
    Write-Host "  1. Open the IETI SEVS shortcut there so the server is running."
    Write-Host '  2. Run ops\allow-lan-access.bat as Administrator (right-click it).'
    Write-Host "  3. Run ops\host-status.bat there - it shows the exact cause."
    exit 1
}

# 3. The host did not answer ping either.
Write-Host "PROBLEM: $hostName did not answer at all." -ForegroundColor Red
Write-Host 'The host device is turned off, asleep, or using a different network.'
Write-Host ''
Write-Host 'Devices this PC has recently seen on the network (arp):'
$entries = arp -a | Select-String 'dynamic' | ForEach-Object {
    ($_ -split '\s+') | Where-Object { $_ -match '^\d{1,3}(\.\d{1,3}){3}$' }
} | Where-Object { $_ -ne '192.168.100.255' }

$real = @($entries | Where-Object { $_ })
if ($real.Count -gt 0) {
    $real | ForEach-Object { Write-Host "  $_" }
    Write-Host ''
    Write-Host 'If the laptop shows here with a different IP, update ops\server-url.txt'
    Write-Host 'with that IP (keep the :8000 port).'
} else {
    Write-Host '  (none - no other device is reachable right now)'
}

Write-Host ''
Write-Host 'Fixes to try:'
Write-Host '  1. Turn the laptop on and wake it up (sleeping laptops cannot serve).'
Write-Host '  2. Make sure both devices use the SAME network (same Wi-Fi / same router).'
Write-Host '  3. On the laptop, run ipconfig and use its IPv4 address in ops\server-url.txt here.'
