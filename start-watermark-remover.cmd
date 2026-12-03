@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-watermark-remover.ps1" %*
if errorlevel 1 (
    echo Watermark Studio could not start. Read the message above.
    if "%~1"=="" pause
    exit /b 1
)
