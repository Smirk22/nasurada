@echo off
setlocal enabledelayedexpansion
title IETI SEVS host status

echo ============================================================
echo  IETI SEVS host status
echo  Run this ON THE HOST (the laptop that owns the database).
echo ============================================================
echo.

echo [1] This laptop's LAN address:
ipconfig | findstr /C:"IPv4"
echo.

set "LANIP="
for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /C:"IPv4"') do (
    if not defined LANIP set "LANIP=%%a"
)
set "LANIP=%LANIP: =%"

echo [2] Is the SEVS server listening on port 8000?
netstat -ano -p tcp | findstr /R /C:":8000 .*LISTENING" > "%TEMP%\sevs_netstat.txt" 2>nul
if errorlevel 1 (
    echo     NOT LISTENING.
    echo     Fix: double-click the IETI SEVS shortcut on this laptop
    echo     and wait for the login page to open.
) else (
    type "%TEMP%\sevs_netstat.txt"
    echo.
    findstr /C:"0.0.0.0:8000" "%TEMP%\sevs_netstat.txt" >nul 2>&1
    if errorlevel 1 (
        findstr /C:"[::]:8000" "%TEMP%\sevs_netstat.txt" >nul 2>&1
        if errorlevel 1 (
            echo     WARNING: the server is bound to 127.0.0.1 only.
            echo     Other devices cannot connect. Close the black PHP window,
            echo     then start again with the IETI SEVS shortcut.
        ) else (
            echo     OK: listening on all interfaces.
        )
    ) else (
        echo     OK: listening on all interfaces.
    )
)
echo.

echo [3] Windows Firewall rule for port 8000:
netsh advfirewall firewall show rule name="IETI SEVS Port 8000" >nul 2>&1
if errorlevel 1 (
    echo     RULE MISSING.
    echo     Fix: right-click ops\allow-lan-access.bat and choose
    echo     "Run as Administrator" once.
) else (
    echo     Rule exists.
)
echo.

echo [4] Can this laptop reach its own server over the LAN address?
if not defined LANIP (
    echo     Could not read the IPv4 address. Run ipconfig manually.
) else (
    powershell -NoProfile -Command "try { $r = Invoke-WebRequest -Uri 'http://!LANIP!:8000/up' -UseBasicParsing -TimeoutSec 5; Write-Host ('     OK: http://!LANIP!:8000/up answered HTTP ' + $r.StatusCode) } catch { Write-Host '     FAILED: http://!LANIP!:8000/up did not answer.'; Write-Host '     The server is not running, or Windows Firewall is blocking port 8000.' }"
)
echo.

echo ============================================================
echo If all four checks pass, this laptop is ready as the host.
echo Other devices should use:  http://!LANIP!:8000
echo ============================================================
echo.
pause
