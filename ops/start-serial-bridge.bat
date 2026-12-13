@echo off
setlocal
cd /d "%~dp0.."

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0serial-bridge.ps1" %*
set "EXITCODE=%ERRORLEVEL%"

if not "%EXITCODE%"=="0" (
    echo.
    echo The serial bridge stopped with exit code %EXITCODE%.
    echo See storage\logs\serial-bridge.log for details.
    pause
)

exit /b %EXITCODE%
