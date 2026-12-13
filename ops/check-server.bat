@echo off
setlocal
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0check-server.ps1"
echo.
pause
