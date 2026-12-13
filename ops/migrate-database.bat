@echo off
setlocal
title IETI SEVS database update

cd /d "%~dp0.."

echo ============================================================
echo  IETI SEVS database update
echo ============================================================
echo.
echo Project folder:
echo   %CD%
echo.

if not exist "artisan" (
    echo ERROR: artisan not found in the folder above.
    echo Copy this file into the project's ops folder and run it again.
    echo.
    pause
    exit /b 1
)

echo [1] Applying database changes...
echo.
php artisan migrate --force
echo.

echo [2] Checking that the required columns exist...
echo.
php ops\check-schema.php
echo.

echo ============================================================
echo If any column says MISSING above, send this window's text
echo to the developer. Otherwise the database is up to date.
echo ============================================================
echo.
pause
