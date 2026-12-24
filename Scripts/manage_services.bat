@echo off
setlocal

:: Check for administrator privileges and relaunch this script with elevation.
net session >nul 2>&1
if %errorlevel% neq 0 (
    powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ^
        "Start-Process -FilePath '%~f0' -Verb RunAs -WorkingDirectory '%~dp0..'"
    exit /b
)

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup.ps1" -ProjectRoot "%~dp0.."
exit /b %errorlevel%
