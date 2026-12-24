@echo off
setlocal

:: Check for administrator privileges and relaunch this script with elevation.
net session >nul 2>&1
if %errorlevel% neq 0 (
    powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ^
        "Start-Process -FilePath '%~f0' -Verb RunAs -WorkingDirectory '%CD%'"
    exit /b
)
