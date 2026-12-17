<#
.SYNOPSIS
    IETI SEVS USB Serial bridge.

.DESCRIPTION
    Reads RFID taps from the Arduino gate controller over USB Serial and posts
    them to the Laravel API (POST /api/rfid-scan). The Laravel response is
    written back to the Arduino so it can beep and send SMS.

    Serial protocol (115200 baud, one line per message):
        Arduino -> PC : SCAN:<UID>:<SCAN_ID>
        PC -> Arduino : RESULT:<SCAN_ID>:<json>

    Every other serial line (boot log, READY:SERIAL, PING, ...) is ignored.

.PARAMETER Port
    COM port of the Arduino, for example COM5. When omitted the script looks
    for an Arduino/USB-serial port and falls back to the only COM port.

.PARAMETER ServerUrl
    Full URL of the scan endpoint. Defaults to the local Laravel server.
    On a client PC point it at the host, for example:
        http://192.168.100.71:8000/api/rfid-scan

.PARAMETER SmsChannel
    Kept for backwards compatibility. SMS is always handed to the Arduino's
    A7670C GSM modem.

.PARAMETER TestScan
    Post a single UID to Laravel and exit. Useful for testing without an
    Arduino connected.

.PARAMETER ListPorts
    Show serial ports and exit.

.EXAMPLE
    .\serial-bridge.ps1
    .\serial-bridge.ps1 -Port COM5
    .\serial-bridge.ps1 -TestScan A1B2C3D4
    .\serial-bridge.ps1 -ListPorts
#>
[CmdletBinding()]
param(
    [string]$Port = "",
    [int]$Baud = 115200,
    [string]$ServerUrl = "",
    [ValidateSet('gsm')]
    [string]$SmsChannel = 'gsm',
    [switch]$Quiet,
    [string]$LogFile = "",
    [int]$ReconnectSeconds = 5,
    [string]$TestScan = "",
    [switch]$ListPorts
)

$ErrorActionPreference = 'Stop'

# ---------------------------------------------------------------------------
# Paths and logging
# ---------------------------------------------------------------------------
$projectRoot = Split-Path $PSScriptRoot -Parent

if (-not $LogFile) {
    $LogFile = Join-Path $projectRoot 'storage\logs\serial-bridge.log'
}
$LogFile = [System.IO.Path]::GetFullPath($LogFile)

$logDir = Split-Path $LogFile -Parent
if (-not (Test-Path -LiteralPath $logDir)) {
    New-Item -ItemType Directory -Path $logDir -Force | Out-Null
}

if (-not $ServerUrl) {
    if ($env:SEVS_SERVER_URL) {
        $ServerUrl = $env:SEVS_SERVER_URL.TrimEnd('/') + '/api/rfid-scan'
    } else {
        $ServerUrl = 'http://127.0.0.1:8000/api/rfid-scan'
    }
}

# Base URL used for the other GSM device endpoints (/api/gsm/...).
$ServerBaseUrl = $ServerUrl -replace '/api/rfid-scan$', ''

# curl.exe is included with Windows 10/11 and is dramatically faster against
# the PHP built-in server than the .NET HTTP client (see Invoke-ScanApi).
$CurlPath = $null
$curlCommand = Get-Command curl.exe -ErrorAction SilentlyContinue
if ($curlCommand) {
    $CurlPath = $curlCommand.Source
}

# One reusable response file for the whole session.
$ResponseFile = Join-Path $env:TEMP ('sevs-bridge-' + $PID + '.response')

# The fallback client must not wait for "100 Continue", which the PHP built-in
# server does not send (it costs roughly 350 ms per request).
try {
    [System.Net.ServicePointManager]::Expect100Continue = $false
} catch {
}

function Write-Log {
    param(
        [Parameter(Mandatory = $true)][string]$Message,
        [ValidateSet('INFO', 'WARN', 'ERROR', 'DEBUG')][string]$Level = 'INFO'
    )

    $line = '{0} [{1}] {2}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Level, $Message

    if (-not $Quiet -and $Level -ne 'DEBUG') {
        Write-Host $line
    }

    try {
        if ((Test-Path -LiteralPath $LogFile) -and ((Get-Item -LiteralPath $LogFile).Length -gt 5MB)) {
            Move-Item -LiteralPath $LogFile -Destination ($LogFile + '.old') -Force
        }
        Add-Content -LiteralPath $LogFile -Value $line -Encoding UTF8
    } catch {
        # Logging must never stop the bridge.
    }
}

# ---------------------------------------------------------------------------
# Serial port detection
# ---------------------------------------------------------------------------
function Get-SerialPortInfo {
    $items = @()

    try {
        $devices = Get-WmiObject -Class Win32_PnPEntity -ErrorAction Stop |
            Where-Object { $_.Name -match '\(COM\d+\)' }

        foreach ($device in $devices) {
            if ($device.Name -match '\((COM\d+)\)') {
                $com = $Matches[1]
                $name = [string]$device.Name
                $maker = [string]$device.Manufacturer
                $score = 0

                if ($name -match 'Arduino') { $score += 100 }
                if ($maker -match 'Arduino') { $score += 100 }
                if ($name -match 'USB Serial Device|USB-SERIAL|CH340|CP210|FTDI|Silicon Labs') {
                    $score += 50
                }

                $items += [pscustomobject]@{
                    Port  = $com
                    Name  = $name
                    Score = $score
                }
            }
        }
    } catch {
        Write-Log "Could not enumerate serial devices: $($_.Exception.Message)" 'DEBUG'
    }

    # Include ports that WMI did not describe (rare, but possible).
    foreach ($name in [System.IO.Ports.SerialPort]::GetPortNames()) {
        if (-not ($items | Where-Object { $_.Port -eq $name })) {
            $items += [pscustomobject]@{
                Port  = $name
                Name  = 'Unknown serial device'
                Score = 0
            }
        }
    }

    return @($items | Sort-Object -Property Score, Port -Descending)
}

function Find-ArduinoPort {
    $items = @(Get-SerialPortInfo)

    if ($items.Count -eq 0) {
        return $null
    }

    $best = $items | Where-Object { $_.Score -gt 0 } | Select-Object -First 1
    if ($best) {
        return $best.Port
    }

    # If only one serial device exists, assume it is the Arduino.
    if ($items.Count -eq 1) {
        return $items[0].Port
    }

    return $null
}

function Show-Ports {
    $items = @(Get-SerialPortInfo)

    if ($items.Count -eq 0) {
        Write-Log 'No serial ports found.' 'WARN'
        return
    }

    foreach ($item in $items) {
        Write-Log ("{0}  {1}" -f $item.Port, $item.Name)
    }
}

# ---------------------------------------------------------------------------
# Laravel request
# ---------------------------------------------------------------------------
# The PHP built-in server answers .NET's POST ~700 ms after the request, while
# curl.exe (shipped with Windows 10/11) gets the same answer in ~40 ms. Use
# curl when it is available and keep the .NET client as a fallback.
function Format-ScanResponse {
    param(
        [Parameter(Mandatory = $true)][int]$Status,
        [string]$Body
    )

    if ([string]::IsNullOrWhiteSpace($Body)) {
        return '{"beep":true,"status":"bridge_unreachable"}'
    }

    # Laravel always returns "beep". If something else answered (proxy, HTML
    # error page), make sure the Arduino still gets a valid decision.
    if ($Body -notmatch '"beep"\s*:') {
        if ($Status -ge 200 -and $Status -lt 300) {
            return '{"beep":false}'
        }
        return '{"beep":true,"status":"bridge_error"}'
    }

    # Keep the response on a single line for the line-based serial protocol.
    return ($Body -replace "`r", ' ' -replace "`n", ' ')
}

function Invoke-ScanApiCurl {
    param(
        [Parameter(Mandatory = $true)][string]$Uid,
        [Parameter(Mandatory = $true)][string]$ScanId
    )

    $payload = @{
        uid         = $Uid
        sms_channel = $SmsChannel
        scan_id     = $ScanId
    } | ConvertTo-Json -Compress

    $status = 0
    $body = ''

    try {
        # Pipe the JSON through stdin. Passing it as a native argument gets
        # mangled by PowerShell 5.1 quoting, and a temp file per tap costs
        # ~100-400 ms in antivirus scanning.
        $statusText = $payload | & $script:CurlPath --silent --show-error --http1.1 --noproxy '*' `
            --connect-timeout 3 --max-time 8 `
            --output $script:ResponseFile --write-out '%{http_code}' `
            --request POST `
            --header 'Content-Type: application/json' `
            --header 'Accept: application/json' `
            --data-binary '@-' `
            $ServerUrl 2>$null

        [void][int]::TryParse(([string]$statusText).Trim(), [ref]$status)

        if ($LASTEXITCODE -ne 0) {
            Write-Log "Laravel request failed (curl exit $LASTEXITCODE)" 'WARN'
            # The response file is reused, so never let a failed request fall
            # back to the previous scan's answer.
            $body = ''
        } elseif (Test-Path -LiteralPath $script:ResponseFile) {
            $body = [System.IO.File]::ReadAllText($script:ResponseFile, [System.Text.Encoding]::UTF8)
        }
    } catch {
        Write-Log "Laravel request failed: $($_.Exception.Message)" 'WARN'
    }

    return Format-ScanResponse -Status $status -Body $body
}

function Invoke-ScanApiWebRequest {
    param(
        [Parameter(Mandatory = $true)][string]$Uid,
        [Parameter(Mandatory = $true)][string]$ScanId
    )

    $payload = @{
        uid         = $Uid
        sms_channel = $SmsChannel
        scan_id     = $ScanId
    } | ConvertTo-Json -Compress

    $bytes = [System.Text.Encoding]::UTF8.GetBytes($payload)
    $response = $null
    $status = 0

    try {
        $request = [System.Net.WebRequest]::Create($ServerUrl)
        $request.Method = 'POST'
        $request.ContentType = 'application/json'
        $request.Accept = 'application/json'
        $request.ContentLength = $bytes.Length
        $request.Timeout = 10000
        $request.ReadWriteTimeout = 10000
        $request.KeepAlive = $false
        $request.Proxy = $null

        $stream = $request.GetRequestStream()
        $stream.Write($bytes, 0, $bytes.Length)
        $stream.Close()

        $response = $request.GetResponse()
        $status = [int]$response.StatusCode
    } catch [System.Net.WebException] {
        if ($_.Exception.Response) {
            $response = $_.Exception.Response
            $status = [int]$response.StatusCode
        } else {
            Write-Log "Laravel request failed: $($_.Exception.Message)" 'WARN'
        }
    } catch {
        Write-Log "Laravel request failed: $($_.Exception.Message)" 'WARN'
    }

    $body = ''

    if ($response) {
        try {
            $reader = New-Object System.IO.StreamReader($response.GetResponseStream())
            $body = $reader.ReadToEnd()
            $reader.Close()
            $response.Close()
        } catch {
            Write-Log "Could not read Laravel response: $($_.Exception.Message)" 'WARN'
        }
    }

    return Format-ScanResponse -Status $status -Body $body
}

function Invoke-ScanApi {
    param(
        [Parameter(Mandatory = $true)][string]$Uid,
        [Parameter(Mandatory = $true)][string]$ScanId
    )

    if ($script:CurlPath) {
        return Invoke-ScanApiCurl -Uid $Uid -ScanId $ScanId
    }

    return Invoke-ScanApiWebRequest -Uid $Uid -ScanId $ScanId
}

# ---------------------------------------------------------------------------
# Open one serial port
# ---------------------------------------------------------------------------
function Open-SerialPort {
    param([Parameter(Mandatory = $true)][string]$Name)

    $serial = New-Object System.IO.Ports.SerialPort
    $serial.PortName = $Name
    $serial.BaudRate = $Baud
    $serial.Parity = [System.IO.Ports.Parity]::None
    $serial.DataBits = 8
    $serial.StopBits = [System.IO.Ports.StopBits]::One
    $serial.Handshake = [System.IO.Ports.Handshake]::None
    $serial.ReadTimeout = 1000
    $serial.WriteTimeout = 1000
    $serial.DtrEnable = $true
    $serial.RtsEnable = $true
    $serial.NewLine = "`n"
    $serial.Encoding = [System.Text.Encoding]::UTF8
    $serial.Open()

    return $serial
}

# ---------------------------------------------------------------------------
# GSM device reports / outbox (relayed from the Arduino serial protocol)
# ---------------------------------------------------------------------------
function Invoke-BridgeJson {
    param(
        [Parameter(Mandatory = $true)][string]$Method,
        [Parameter(Mandatory = $true)][string]$Path,
        [string]$JsonBody = ''
    )

    $url = $ServerBaseUrl.TrimEnd('/') + '/' + $Path.TrimStart('/')
    $body = ''

    try {
        if ($script:CurlPath) {
            $curlArgs = @(
                '--silent', '--show-error', '--http1.1', '--noproxy', '*',
                '--connect-timeout', '3', '--max-time', '8',
                '--output', $script:ResponseFile, '--write-out', '%{http_code}',
                '--request', $Method,
                '--header', 'Accept: application/json'
            )

            if ($JsonBody -ne '') {
                $curlArgs += @('--header', 'Content-Type: application/json', '--data-binary', '@-')
            }

            $curlArgs += $url

            if ($JsonBody -ne '') {
                $null = $JsonBody | & $script:CurlPath @curlArgs 2>$null
            } else {
                $null = & $script:CurlPath @curlArgs 2>$null
            }

            if ($LASTEXITCODE -ne 0) {
                Write-Log "Bridge API $Method $Path failed (curl exit $LASTEXITCODE)" 'WARN'
                return ''
            }

            if (Test-Path -LiteralPath $script:ResponseFile) {
                $body = [System.IO.File]::ReadAllText($script:ResponseFile, [System.Text.Encoding]::UTF8)
            }
        } else {
            $request = [System.Net.WebRequest]::Create($url)
            $request.Method = $Method
            $request.Accept = 'application/json'
            $request.Timeout = 8000
            $request.ReadWriteTimeout = 8000
            $request.KeepAlive = $false
            $request.Proxy = $null

            if ($JsonBody -ne '') {
                $bytes = [System.Text.Encoding]::UTF8.GetBytes($JsonBody)
                $request.ContentType = 'application/json'
                $request.ContentLength = $bytes.Length
                $stream = $request.GetRequestStream()
                $stream.Write($bytes, 0, $bytes.Length)
                $stream.Close()
            }

            $response = $request.GetResponse()
            $reader = New-Object System.IO.StreamReader($response.GetResponseStream())
            $body = $reader.ReadToEnd()
            $reader.Close()
            $response.Close()
        }
    } catch {
        Write-Log "Bridge API $Method $Path failed: $($_.Exception.Message)" 'WARN'
        return ''
    }

    return $body
}

# ---------------------------------------------------------------------------
# One-shot modes
# ---------------------------------------------------------------------------
if ($ListPorts) {
    Show-Ports
    exit 0
}

if ($TestScan) {
    $scanId = 'test-' + (Get-Date -Format 'yyyyMMddHHmmssfff')
    $transport = if ($CurlPath) { 'curl' } else { '.NET WebRequest' }
    Write-Log "Test scan $TestScan (scan $scanId) via $transport -> $ServerUrl"
    $stopwatch = [System.Diagnostics.Stopwatch]::StartNew()
    $body = Invoke-ScanApi -Uid $TestScan -ScanId $scanId
    $stopwatch.Stop()
    Write-Log ("Response ({0} ms): {1}" -f [int]$stopwatch.Elapsed.TotalMilliseconds, $body)
    Remove-Item -LiteralPath $ResponseFile -Force -ErrorAction SilentlyContinue
    exit 0
}

# ---------------------------------------------------------------------------
# Single instance
# ---------------------------------------------------------------------------
$mutex = $null
$ownsMutex = $false

try {
    $mutex = New-Object System.Threading.Mutex($false, 'Local\IETI_SEVS_SerialBridge')
    $ownsMutex = $mutex.WaitOne(0)
} catch {
    Write-Log "Could not create single-instance lock: $($_.Exception.Message)" 'DEBUG'
    $mutex = $null
    $ownsMutex = $false
}

if (-not $ownsMutex) {
    Write-Log 'Another serial bridge is already running.' 'WARN'
    exit 0
}

# ---------------------------------------------------------------------------
# Main loop
# ---------------------------------------------------------------------------
$fixedPort = $Port
$serial = $null
$currentPort = ''
$missingLogged = $false
$openFailLogged = ''
$timeoutCount = 0

Write-Log 'IETI SEVS serial bridge starting.'
Write-Log "Laravel endpoint: $ServerUrl"
Write-Log "SMS channel: $SmsChannel"
if ($CurlPath) {
    Write-Log 'HTTP transport: curl (fast)'
} else {
    Write-Log 'HTTP transport: .NET WebRequest (curl.exe not found)' 'WARN'
}

try {
    while ($true) {
        if (-not $serial -or -not $serial.IsOpen) {
            if (-not $Port) {
                $Port = Find-ArduinoPort
            }

            if (-not $Port) {
                if (-not $missingLogged) {
                    Write-Log 'No Arduino serial port found. Plug in the USB cable or pass -Port COMx.' 'WARN'
                    $missingLogged = $true
                }
                Start-Sleep -Seconds $ReconnectSeconds
                $Port = ''
                continue
            }

            try {
                $serial = Open-SerialPort -Name $Port
                $currentPort = $Port
                $missingLogged = $false
                $openFailLogged = ''
                $timeoutCount = 0
                Write-Log "Connected to $Port at $Baud baud. Waiting for taps..."
            } catch {
                $reason = $_.Exception.Message
                if ($reason -match 'denied|busy|in use') {
                    $message = "Cannot open $Port : the port is in use. Close the Arduino IDE Serial Monitor (or any other program using that port) and leave it closed; the bridge retries automatically."
                } else {
                    $message = "Cannot open $Port : $reason"
                }

                # Do not repeat the same warning every retry.
                if ($openFailLogged -ne $message) {
                    Write-Log $message 'WARN'
                    $openFailLogged = $message
                } else {
                    Write-Log $message 'DEBUG'
                }

                $serial = $null
                $currentPort = ''
                if (-not $fixedPort) {
                    $Port = ''
                }
                Start-Sleep -Seconds $ReconnectSeconds
                continue
            }
        }

        try {
            $line = $serial.ReadLine()
        } catch [System.TimeoutException] {
            $timeoutCount++

            # After 15 quiet seconds, check whether the USB device was removed.
            if ($timeoutCount -ge 15) {
                $timeoutCount = 0
                $available = [System.IO.Ports.SerialPort]::GetPortNames()

                if ($currentPort -and ($available -notcontains $currentPort)) {
                    Write-Log "Port $currentPort disappeared. Waiting for the Arduino..." 'WARN'
                    try { $serial.Close() } catch {}
                    $serial = $null
                    $currentPort = ''
                    if (-not $fixedPort) {
                        $Port = ''
                    }
                }
            }
            continue
        } catch {
            Write-Log "Serial read failed on $currentPort : $($_.Exception.Message)" 'WARN'
            try { $serial.Close() } catch {}
            $serial = $null
            $currentPort = ''
            if (-not $fixedPort) {
                $Port = ''
            }
            Start-Sleep -Seconds 1
            continue
        }

        $timeoutCount = 0
        $line = $line.Trim()
        if (-not $line) {
            continue
        }

        if ($line -match '^SCAN:([^:]+):(.+)$') {
            $uid = $Matches[1].Trim()
            $scanId = $Matches[2].Trim()

            $stopwatch = [System.Diagnostics.Stopwatch]::StartNew()
            $body = Invoke-ScanApi -Uid $uid -ScanId $scanId
            $stopwatch.Stop()

            try {
                $serial.WriteLine(('RESULT:{0}:{1}' -f $scanId, $body))
                $serial.BaseStream.Flush()
            } catch {
                Write-Log "Could not send result for $scanId : $($_.Exception.Message)" 'WARN'
                try { $serial.Close() } catch {}
                $serial = $null
                $currentPort = ''
                if (-not $fixedPort) {
                    $Port = ''
                }
                continue
            }

            # Log after the Arduino already has its answer, so file/console I/O
            # never adds latency to the tap.
            Write-Log ("Card {0} (scan {1}) [{2} ms] -> {3}" -f $uid, $scanId, [int]$stopwatch.Elapsed.TotalMilliseconds, $body)
        } elseif ($line -match '^GSM:(/api/[^:]+):(.*)$') {
            # GSM modem report from the Arduino (SMS delivery, health, auto load).
            $gsmPath = $Matches[1].Trim()
            $gsmBody = $Matches[2]
            $reply = Invoke-BridgeJson -Method 'POST' -Path $gsmPath -JsonBody $gsmBody
            Write-Log ("GSM report {0} -> {1}" -f $gsmPath, $reply) 'DEBUG'
        } elseif ($line -eq 'GSMPOLL') {
            # The Arduino asks for queued SMS messages (e.g. Super Admin resend).
            $outbox = Invoke-BridgeJson -Method 'GET' -Path '/api/gsm/outbox'

            if ($outbox -and $outbox.Trim() -ne '') {
                try {
                    $parsed = $outbox | ConvertFrom-Json

                    foreach ($msg in @($parsed.messages)) {
                        if ($null -eq $msg) { continue }

                        $logId = [string]$msg.log_id
                        $to = [string]$msg.to
                        if ([string]::IsNullOrWhiteSpace($to)) { $to = [string]$msg.phone }
                        $text = ([string]$msg.message) -replace "`r", ' ' -replace "`n", ' '

                        if ($logId -and $to -and $text) {
                            $serial.WriteLine(('SENDSMS:{0}|{1}|{2}' -f $logId, $to, $text))
                            $serial.BaseStream.Flush()
                            Write-Log "Queued SMS #$logId relayed to Arduino for $to." 'DEBUG'
                        }
                    }
                } catch {
                    Write-Log "Could not parse GSM outbox response: $($_.Exception.Message)" 'WARN'
                }
            }
        } elseif ($line -eq 'PING') {
            try { $serial.WriteLine('PONG') } catch {}
        } else {
            Write-Log "Arduino: $line" 'DEBUG'
        }
    }
} finally {
    if ($serial) {
        try { $serial.Close() } catch {}
    }
    Remove-Item -LiteralPath $ResponseFile -Force -ErrorAction SilentlyContinue
    if ($mutex -and $ownsMutex) {
        try { $mutex.ReleaseMutex() } catch {}
    }
    if ($mutex) {
        try { $mutex.Dispose() } catch {}
    }
}
