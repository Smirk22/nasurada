# IETI SEVS - check the shared server from the CLIENT device.
# Run ops\check-server.bat (this file is called by it).
#
# If the configured address does not answer, this script scans the local
# network for a machine with port 8000 open (the IETI SEVS host) and offers
# to update ops\server-url.txt for you.

$ErrorActionPreference = 'SilentlyContinue'

$opsDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$urlFile = Join-Path $opsDir 'server-url.txt'
$defaultUrl = 'http://192.168.100.2:8000'
$port = 8000

function Read-ConfiguredUrl {
    param($fallback)
    $value = $fallback
    if (Test-Path $urlFile) {
        foreach ($line in Get-Content $urlFile) {
            $line = $line.Trim()
            if ($line -ne '' -and -not $line.StartsWith('#') -and -not $line.StartsWith(';')) {
                $value = $line
                break
            }
        }
    }
    if ($value -notmatch '^https?://') { $value = "http://$value" }
    $value = $value.TrimEnd('/')
    if ($value.ToLower().EndsWith('/login')) { $value = $value.Substring(0, $value.Length - 6) }
    return $value
}

function Update-ServerUrl {
    param($newUrl)
    $content = @(
        '# IETI SEVS shared server address.',
        '#',
        '# Put this file on the CLIENT device - the one that should NOT start its own',
        '# database. On the HOST device, run the normal "IETI SEVS" shortcut instead.',
        '#',
        '# Use the base address only (no /login, no trailing slash).',
        '# Replace this address with the host device current LAN IP.',
        $newUrl
    )
    Set-Content -Path $urlFile -Value $content -Encoding ASCII
}

function Get-LocalSubnets {
    $subnets = @()
    $addresses = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' }

    foreach ($addr in $addresses) {
        $octets = $addr.IPAddress.Split('.')
        $subnets += ($octets[0..2] -join '.')
    }

    return ($subnets | Select-Object -Unique)
}

function Test-Port {
    param($ip, $tcpPort)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $result = $client.BeginConnect($ip, $tcpPort, $null, $null)
        if ($result.AsyncWaitHandle.WaitOne(400, $false) -and $client.Connected) {
            $client.EndConnect($result)
            return $true
        }
        return $false
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Find-HostsWithPortOpen {
    param($subnets, $tcpPort)
    $found = @()
    $localIps = (Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue).IPAddress

    foreach ($subnet in $subnets) {
        Write-Host "Scanning $subnet.1-254 for port $tcpPort..." -ForegroundColor DarkGray
        foreach ($i in 1..254) {
            $ip = "$subnet.$i"
            if ($localIps -contains $ip) { continue }
            if (Test-Port -ip $ip -tcpPort $tcpPort) {
                $found += $ip
            }
        }
    }

    return $found
}

$serverUrl = Read-ConfiguredUrl $defaultUrl
$uri = [Uri]$serverUrl
$hostName = $uri.Host

Write-Host ''
Write-Host 'IETI SEVS server check' -ForegroundColor Cyan
Write-Host "Configured address: $serverUrl"
Write-Host ''

if (Test-Port -ip $hostName -tcpPort $port) {
    Write-Host "Port $port is OPEN on $hostName." -ForegroundColor Green

    try {
        $response = Invoke-WebRequest -Uri "$serverUrl/up" -UseBasicParsing -TimeoutSec 5
        Write-Host "The server answered /up with HTTP $($response.StatusCode)." -ForegroundColor Green
        Write-Host 'Everything looks good. Run "IETI SEVS (Connect to Host)" to open the app.'
        exit 0
    } catch {
        Write-Host 'The port is open but /up did not answer yet.' -ForegroundColor Yellow
        Write-Host 'The server may still be starting. Wait 10 seconds and run this check again.'
        exit 1
    }
}

Write-Host "No server answered on $hostName port $port." -ForegroundColor Yellow
Write-Host 'Looking for the host device on this network...'
Write-Host ''

$subnets = Get-LocalSubnets
$candidates = Find-HostsWithPortOpen -subnets $subnets -tcpPort $port

if ($candidates.Count -eq 0) {
    Write-Host ''
    Write-Host 'PROBLEM: no device on this network is running the IETI SEVS server.' -ForegroundColor Red
    Write-Host ''
    Write-Host 'On the HOST (laptop) do these in order:'
    Write-Host '  1. Turn it on and wake it up (sleeping laptops cannot serve).'
    Write-Host '  2. Double-click the IETI SEVS shortcut and wait for the login page.'
    Write-Host '  3. Run ops\allow-lan-access.bat as Administrator (right-click > Run as administrator).'
    Write-Host '  4. Run ops\host-status.bat there - it shows the exact cause.'
    Write-Host ''
    Write-Host 'Also confirm both devices use the same network:'
    Write-Host '  - On this PC:   ipconfig   (look at IPv4 and Default Gateway)'
    Write-Host '  - On the laptop: ipconfig  (same first three numbers and same gateway)'
    Write-Host '  If the laptop is on a different Wi-Fi/router, they cannot see each other.'
    exit 1
}

Write-Host ''
Write-Host 'Found a server at:' -ForegroundColor Green
$candidates | ForEach-Object { Write-Host "  http://${_}:$port" -ForegroundColor Green }

$newUrl = "http://$($candidates[0]):$port"
Update-ServerUrl $newUrl

Write-Host ''
Write-Host "Updated ops\server-url.txt to $newUrl" -ForegroundColor Green
Write-Host 'Run "IETI SEVS (Connect to Host)" now.'
exit 0
