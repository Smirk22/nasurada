<#
.SYNOPSIS
    IETI SEVS unified control menu.

.DESCRIPTION
    One window for the everyday IETI SEVS actions: start the host server
    (optionally with the RFID gate bridge), connect to a host as a client,
    start the bridge only, open diagnostics, back up the database, update
    the database, and run the one-time Administrator setup tools.
    Every action calls the existing scripts in this ops folder.

.PARAMETER Action
    Menu (default) opens the window. Any other value runs that action
    directly, which is useful from a terminal or another script.

.PARAMETER NoBridge
    With -Action Host, start the server without the RFID gate bridge even
    if an Arduino is connected.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File ops\sevs-menu.ps1

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File ops\sevs-menu.ps1 -Action HostStatus
#>
[CmdletBinding()]
param(
    [ValidateSet('Menu', 'Host', 'ConnectHost', 'BridgeOnly', 'HostStatus', 'CheckServer', 'BackupNow', 'UpdateDatabase', 'AllowLan', 'InstallBackupTask')]
    [string]$Action = 'Menu',

    [switch]$NoBridge
)

$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing

$script:OpsDir = $PSScriptRoot
$script:ProjectRoot = Split-Path -Parent $script:OpsDir
$script:Form = $null
$script:StatusLabel = $null
$script:ChkBridge = $null

# ---------------------------------------------------------------------------
# Detection helpers
# ---------------------------------------------------------------------------
function Test-ArduinoConnected {
    $devices = @()

    try {
        $devices = @(Get-CimInstance -ClassName Win32_PnPEntity -ErrorAction Stop |
            Where-Object { $_.Name -match '\(COM\d+\)' })
    } catch {
        try {
            $devices = @(Get-WmiObject -Class Win32_PnPEntity -ErrorAction Stop |
                Where-Object { $_.Name -match '\(COM\d+\)' })
        } catch {
            return $false
        }
    }

    foreach ($device in $devices) {
        $text = [string]$device.Name + ' ' + [string]$device.Manufacturer
        if ($text -match 'Arduino|USB Serial Device|USB-SERIAL|CH340|CP210|FTDI|Silicon Labs') {
            return $true
        }
    }

    return $false
}

function Test-BridgeRunning {
    $processes = @()

    try {
        $processes = @(Get-CimInstance -ClassName Win32_Process -Filter "Name = 'powershell.exe'" -ErrorAction Stop)
    } catch {
        try {
            $processes = @(Get-WmiObject -Class Win32_Process -Filter "Name = 'powershell.exe'" -ErrorAction Stop)
        } catch {
            return $false
        }
    }

    foreach ($process in $processes) {
        if ($process.CommandLine -and ([string]$process.CommandLine) -match 'serial-bridge\.ps1') {
            return $true
        }
    }

    return $false
}

# ---------------------------------------------------------------------------
# Launchers (these wrap the existing scripts in ops\)
# ---------------------------------------------------------------------------
function Start-BridgeWindow {
    $bridgeScript = Join-Path $script:OpsDir 'serial-bridge.ps1'

    Start-Process -FilePath 'powershell.exe' `
        -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', ('"' + $bridgeScript + '"')) `
        -WorkingDirectory $script:ProjectRoot
}

function Start-HostLauncher {
    param([bool]$StartBridge = $true)

    $useBridge = $false

    if ($StartBridge -and -not (Test-BridgeRunning)) {
        $useBridge = Test-ArduinoConnected
    }

    $launcher = Join-Path $script:OpsDir 'start-sevs.vbs'
    Start-Process -FilePath 'wscript.exe' -ArgumentList ('"' + $launcher + '"') -WorkingDirectory $script:ProjectRoot

    if ($useBridge) {
        # Give the PHP server a moment to bind port 8000 before the bridge starts.
        Start-Sleep -Seconds 3
        Start-BridgeWindow
    }
}

function Start-ClientLauncher {
    $launcher = Join-Path $script:OpsDir 'connect-to-server.vbs'
    Start-Process -FilePath 'wscript.exe' -ArgumentList ('"' + $launcher + '"') -WorkingDirectory $script:ProjectRoot
}

function Start-ConsoleBatch {
    param(
        [Parameter(Mandatory = $true)][string]$BatchName,
        [switch]$PauseAfter
    )

    $batch = Join-Path $script:OpsDir $BatchName
    $cmdArgs = '/c call "' + $batch + '"'
    if ($PauseAfter) {
        $cmdArgs += ' & echo. & pause'
    }

    Start-Process -FilePath 'cmd.exe' -ArgumentList $cmdArgs -WorkingDirectory $script:ProjectRoot
}

function Start-ElevatedBatch {
    param([Parameter(Mandatory = $true)][string]$BatchName)

    $batch = Join-Path $script:OpsDir $BatchName

    try {
        Start-Process -FilePath 'cmd.exe' -ArgumentList ('/c call "' + $batch + '"') -Verb RunAs -WorkingDirectory $script:ProjectRoot
        return $true
    } catch {
        [void][System.Windows.Forms.MessageBox]::Show(
            "Administrator permission was cancelled or could not be started.`n`n" + $_.Exception.Message,
            'IETI SEVS',
            [System.Windows.Forms.MessageBoxButtons]::OK,
            [System.Windows.Forms.MessageBoxIcon]::Warning
        )
        return $false
    }
}

function Set-MenuStatus {
    param([string]$Text)

    if ($script:StatusLabel) {
        $script:StatusLabel.Text = $Text
    }
}

function Show-MenuError {
    param($ErrorRecord)

    [void][System.Windows.Forms.MessageBox]::Show(
        "The action could not be started.`n`n" + $ErrorRecord.Exception.Message,
        'IETI SEVS',
        [System.Windows.Forms.MessageBoxButtons]::OK,
        [System.Windows.Forms.MessageBoxIcon]::Error
    )
}

function Invoke-SevsAction {
    param(
        [Parameter(Mandatory = $true)][string]$Name,
        [bool]$StartBridge = $true
    )

    switch ($Name) {
        'Host' {
            Start-HostLauncher -StartBridge $StartBridge
        }
        'ConnectHost' {
            Start-ClientLauncher
        }
        'BridgeOnly' {
            if (Test-BridgeRunning) {
                Set-MenuStatus 'RFID gate bridge is already running.'
            } else {
                Start-BridgeWindow
                Set-MenuStatus 'RFID gate bridge started in a separate window.'
            }
        }
        'HostStatus' {
            Start-ConsoleBatch -BatchName 'host-status.bat'
            Set-MenuStatus 'Opened Host status in a separate window.'
        }
        'CheckServer' {
            Start-ConsoleBatch -BatchName 'check-server.bat'
            Set-MenuStatus 'Opened server check in a separate window.'
        }
        'BackupNow' {
            Start-ConsoleBatch -BatchName 'backup-sevs.bat' -PauseAfter
            Set-MenuStatus 'Running a database backup in a separate window.'
        }
        'UpdateDatabase' {
            Start-ConsoleBatch -BatchName 'migrate-database.bat'
            Set-MenuStatus 'Running the database update in a separate window.'
        }
        'AllowLan' {
            if (Start-ElevatedBatch -BatchName 'allow-lan-access.bat') {
                Set-MenuStatus 'Opened Allow LAN Access - approve the Administrator prompt.'
            }
        }
        'InstallBackupTask' {
            if (Start-ElevatedBatch -BatchName 'install-backup-task.bat') {
                Set-MenuStatus 'Opened Install Daily Backup Task - approve the Administrator prompt.'
            }
        }
    }
}

# ---------------------------------------------------------------------------
# Window
# ---------------------------------------------------------------------------
function New-MenuButton {
    param(
        [Parameter(Mandatory = $true)][string]$Text,
        [int]$X,
        [int]$Y,
        [int]$Width,
        [int]$Height,
        [double]$FontSize = 9.5,
        [switch]$Primary,
        [switch]$Bold
    )

    $button = New-Object System.Windows.Forms.Button
    $button.Text = $Text
    $button.Location = New-Object System.Drawing.Point($X, $Y)
    $button.Size = New-Object System.Drawing.Size($Width, $Height)
    $button.Cursor = [System.Windows.Forms.Cursors]::Hand
    $button.FlatStyle = [System.Windows.Forms.FlatStyle]::Flat
    $button.UseVisualStyleBackColor = $false

    $style = [System.Drawing.FontStyle]::Regular
    if ($Primary -or $Bold) {
        $style = [System.Drawing.FontStyle]::Bold
    }
    $button.Font = New-Object System.Drawing.Font('Segoe UI', $FontSize, $style)

    if ($Primary) {
        $button.BackColor = [System.Drawing.Color]::FromArgb(21, 101, 192)
        $button.ForeColor = [System.Drawing.Color]::White
        $button.FlatAppearance.BorderSize = 0
        $button.FlatAppearance.MouseOverBackColor = [System.Drawing.Color]::FromArgb(30, 136, 229)
        $button.FlatAppearance.MouseDownBackColor = [System.Drawing.Color]::FromArgb(13, 71, 161)
    } else {
        $button.BackColor = [System.Drawing.Color]::White
        $button.ForeColor = [System.Drawing.Color]::FromArgb(31, 41, 55)
        $button.FlatAppearance.BorderSize = 1
        $button.FlatAppearance.BorderColor = [System.Drawing.Color]::FromArgb(203, 213, 225)
        $button.FlatAppearance.MouseOverBackColor = [System.Drawing.Color]::FromArgb(234, 242, 251)
        $button.FlatAppearance.MouseDownBackColor = [System.Drawing.Color]::FromArgb(214, 232, 248)
    }

    return $button
}

function New-MenuGroup {
    param(
        [Parameter(Mandatory = $true)][string]$Title,
        [int]$X,
        [int]$Y,
        [int]$Width,
        [int]$Height
    )

    $group = New-Object System.Windows.Forms.GroupBox
    $group.Text = $Title
    $group.Location = New-Object System.Drawing.Point($X, $Y)
    $group.Size = New-Object System.Drawing.Size($Width, $Height)
    $group.BackColor = [System.Drawing.Color]::White
    $group.ForeColor = [System.Drawing.Color]::FromArgb(30, 64, 99)
    $group.Font = New-Object System.Drawing.Font('Segoe UI', 9, [System.Drawing.FontStyle]::Bold)

    return $group
}

function Show-SevsMenu {
    [System.Windows.Forms.Application]::EnableVisualStyles()

    $form = New-Object System.Windows.Forms.Form
    $form.Text = 'IETI SEVS'
    $form.ClientSize = New-Object System.Drawing.Size(500, 554)
    $form.StartPosition = [System.Windows.Forms.FormStartPosition]::CenterScreen
    $form.FormBorderStyle = [System.Windows.Forms.FormBorderStyle]::FixedDialog
    $form.MaximizeBox = $false
    $form.MinimizeBox = $false
    $form.ShowInTaskbar = $true
    $form.BackColor = [System.Drawing.Color]::FromArgb(242, 245, 248)
    $form.Font = New-Object System.Drawing.Font('Segoe UI', 9)

    # --- Header ------------------------------------------------------------
    $header = New-Object System.Windows.Forms.Panel
    $header.Location = New-Object System.Drawing.Point(0, 0)
    $header.Size = New-Object System.Drawing.Size(500, 78)
    $header.BackColor = [System.Drawing.Color]::FromArgb(16, 42, 67)

    $titleLabel = New-Object System.Windows.Forms.Label
    $titleLabel.Text = 'IETI SEVS'
    $titleLabel.Location = New-Object System.Drawing.Point(20, 11)
    $titleLabel.Size = New-Object System.Drawing.Size(460, 32)
    $titleLabel.Font = New-Object System.Drawing.Font('Segoe UI', 18, [System.Drawing.FontStyle]::Bold)
    $titleLabel.ForeColor = [System.Drawing.Color]::White
    $titleLabel.BackColor = [System.Drawing.Color]::Transparent

    $subtitleLabel = New-Object System.Windows.Forms.Label
    $subtitleLabel.Text = 'Host, client, RFID gate, backups, and diagnostics in one place'
    $subtitleLabel.Location = New-Object System.Drawing.Point(22, 46)
    $subtitleLabel.Size = New-Object System.Drawing.Size(462, 20)
    $subtitleLabel.Font = New-Object System.Drawing.Font('Segoe UI', 9)
    $subtitleLabel.ForeColor = [System.Drawing.Color]::FromArgb(203, 220, 235)
    $subtitleLabel.BackColor = [System.Drawing.Color]::Transparent

    $header.Controls.Add($titleLabel)
    $header.Controls.Add($subtitleLabel)
    $form.Controls.Add($header)

    # --- Group 1: run the system ------------------------------------------
    $groupRun = New-MenuGroup -Title 'Run the system' -X 14 -Y 90 -Width 472 -Height 188

    $btnHost = New-MenuButton -Text 'Start IETI SEVS on this PC (Host)' -X 14 -Y 22 -Width 444 -Height 38 -FontSize 10 -Primary

    $chkBridge = New-Object System.Windows.Forms.CheckBox
    $chkBridge.Text = 'Also start the RFID gate bridge if an Arduino is connected'
    $chkBridge.Location = New-Object System.Drawing.Point(14, 64)
    $chkBridge.Size = New-Object System.Drawing.Size(444, 22)
    $chkBridge.Font = New-Object System.Drawing.Font('Segoe UI', 8.75)
    $chkBridge.ForeColor = [System.Drawing.Color]::FromArgb(75, 85, 99)
    $chkBridge.BackColor = [System.Drawing.Color]::White
    $chkBridge.Checked = $true
    $chkBridge.Cursor = [System.Windows.Forms.Cursors]::Hand

    $btnConnect = New-MenuButton -Text 'Connect to Host (Client PC)' -X 14 -Y 90 -Width 444 -Height 36
    $btnBridge = New-MenuButton -Text 'Start RFID Gate Bridge only' -X 14 -Y 132 -Width 444 -Height 36

    $groupRun.Controls.Add($btnHost)
    $groupRun.Controls.Add($chkBridge)
    $groupRun.Controls.Add($btnConnect)
    $groupRun.Controls.Add($btnBridge)
    $form.Controls.Add($groupRun)

    # --- Group 2: checks and maintenance ----------------------------------
    $groupChecks = New-MenuGroup -Title 'Checks and maintenance' -X 14 -Y 290 -Width 472 -Height 118

    $btnHostStatus = New-MenuButton -Text 'Host status check' -X 14 -Y 24 -Width 218 -Height 36
    $btnCheckServer = New-MenuButton -Text 'Find / check server' -X 240 -Y 24 -Width 218 -Height 36
    $btnBackup = New-MenuButton -Text 'Backup database now' -X 14 -Y 68 -Width 218 -Height 36
    $btnMigrate = New-MenuButton -Text 'Update database (migrate)' -X 240 -Y 68 -Width 218 -Height 36

    $groupChecks.Controls.Add($btnHostStatus)
    $groupChecks.Controls.Add($btnCheckServer)
    $groupChecks.Controls.Add($btnBackup)
    $groupChecks.Controls.Add($btnMigrate)
    $form.Controls.Add($groupChecks)

    # --- Group 3: one-time setup ------------------------------------------
    $groupSetup = New-MenuGroup -Title 'One-time setup (Administrator)' -X 14 -Y 420 -Width 472 -Height 76

    $btnAllowLan = New-MenuButton -Text 'Allow LAN access (firewall)' -X 14 -Y 24 -Width 218 -Height 36
    $btnInstallTask = New-MenuButton -Text 'Install daily backup task' -X 240 -Y 24 -Width 218 -Height 36

    $groupSetup.Controls.Add($btnAllowLan)
    $groupSetup.Controls.Add($btnInstallTask)
    $form.Controls.Add($groupSetup)

    # --- Footer -----------------------------------------------------------
    $statusLabel = New-Object System.Windows.Forms.Label
    $statusLabel.Text = 'Ready.'
    $statusLabel.Location = New-Object System.Drawing.Point(16, 512)
    $statusLabel.Size = New-Object System.Drawing.Size(378, 32)
    $statusLabel.Font = New-Object System.Drawing.Font('Segoe UI', 9)
    $statusLabel.ForeColor = [System.Drawing.Color]::FromArgb(71, 85, 105)
    $statusLabel.TextAlign = [System.Drawing.ContentAlignment]::MiddleLeft
    $form.Controls.Add($statusLabel)

    $btnClose = New-MenuButton -Text 'Close' -X 402 -Y 510 -Width 84 -Height 32 -FontSize 9
    $btnClose.DialogResult = [System.Windows.Forms.DialogResult]::Cancel
    $form.Controls.Add($btnClose)
    $form.CancelButton = $btnClose

    $script:Form = $form
    $script:StatusLabel = $statusLabel
    $script:ChkBridge = $chkBridge

    # --- Click handlers ---------------------------------------------------
    $btnHost.Add_Click({
        $script:Form.Hide()
        try {
            Invoke-SevsAction -Name 'Host' -StartBridge ([bool]$script:ChkBridge.Checked)
        } catch {
            Show-MenuError $_
        }
        $script:Form.Close()
    })

    $btnConnect.Add_Click({
        $script:Form.Hide()
        try {
            Invoke-SevsAction -Name 'ConnectHost'
        } catch {
            Show-MenuError $_
        }
        $script:Form.Close()
    })

    $btnBridge.Add_Click({
        try {
            Invoke-SevsAction -Name 'BridgeOnly'
        } catch {
            Show-MenuError $_
        }
    })

    $btnHostStatus.Add_Click({
        try {
            Invoke-SevsAction -Name 'HostStatus'
        } catch {
            Show-MenuError $_
        }
    })

    $btnCheckServer.Add_Click({
        try {
            Invoke-SevsAction -Name 'CheckServer'
        } catch {
            Show-MenuError $_
        }
    })

    $btnBackup.Add_Click({
        try {
            Invoke-SevsAction -Name 'BackupNow'
        } catch {
            Show-MenuError $_
        }
    })

    $btnMigrate.Add_Click({
        try {
            Invoke-SevsAction -Name 'UpdateDatabase'
        } catch {
            Show-MenuError $_
        }
    })

    $btnAllowLan.Add_Click({
        try {
            Invoke-SevsAction -Name 'AllowLan'
        } catch {
            Show-MenuError $_
        }
    })

    $btnInstallTask.Add_Click({
        try {
            Invoke-SevsAction -Name 'InstallBackupTask'
        } catch {
            Show-MenuError $_
        }
    })

    $btnClose.Add_Click({
        $script:Form.Close()
    })

    [void]$form.ShowDialog()

    $script:Form = $null
    $script:StatusLabel = $null
    $script:ChkBridge = $null
}

# ---------------------------------------------------------------------------
# Entry point
# ---------------------------------------------------------------------------
if ($Action -eq 'Menu') {
    Show-SevsMenu
} else {
    try {
        Invoke-SevsAction -Name $Action -StartBridge (-not $NoBridge.IsPresent)
    } catch {
        Write-Error $_
        exit 1
    }
}
