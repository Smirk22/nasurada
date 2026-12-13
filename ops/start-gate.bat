@echo off
REM Start IETI SEVS and the USB Serial bridge together.
REM Use this when the Arduino is connected to this PC by USB.

start "" wscript.exe "%~dp0start-sevs.vbs"

REM Give the PHP server a moment to bind port 8000 before the bridge starts.
timeout /t 3 /nobreak >nul

start "IETI SEVS serial bridge" powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0serial-bridge.ps1"

exit /b 0
