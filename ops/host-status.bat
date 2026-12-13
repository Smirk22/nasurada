@echo off
setlocal
title IETI SEVS host status

echo ============================================================
echo  IETI SEVS host status
echo  Run this ON THE HOST (the laptop that owns the database).
echo ============================================================
echo.

echo [1] This laptop's LAN address:
ipconfig | findstr /C:"IPv4"
echo.

echo [2] Is the SEVS server listening on port 8000?
netstat -ano -p tcp | findstr /R /C:":8000 .*LISTENING"
if errorlevel 1 (
    echo     NOT LISTENING.
    echo     Fix: double-click the IETI SEVS shortcut on this laptop
    echo     and wait for the login page to open.
) else (
    echo     LISTENING. Check the address in front of :8000:
    echo     - 0.0.0.0:8000    = correct, other devices can connect.
    echo     - 127.0.0.1:8000  = wrong, the server only accepts
    echo       connections on this laptop. Close it and start it
    echo       again with the IETI SEVS shortcut.
)
echo.

echo [3] Windows Firewall rule for port 8000:
netsh advfirewall firewall show rule name="IETI SEVS Port 8000" >nul 2>&1
if errorlevel 1 (
    echo     RULE MISSING.
    echo     Fix: right-click ops\allow-lan-access.bat and choose
    echo     "Run as administrator" once.
) else (
    echo     Rule exists.
)
echo.

echo If all three lines above look correct, other devices on this
echo network should be able to open http://^<this laptop's IP^>:8000
echo.
pause
