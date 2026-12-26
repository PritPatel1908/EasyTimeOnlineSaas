@echo off
setlocal

:: Check for administrator privileges and relaunch this script with elevation.
net session >nul 2>&1
if %errorlevel% neq 0 (
    powershell.exe -NoProfile -ExecutionPolicy Bypass -Command ^
        "Start-Process -FilePath '%~f0' -Verb RunAs -WorkingDirectory '%~dp0..' -Wait"
    exit /b
)

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup.ps1" -ProjectRoot "%~dp0.."
if errorlevel 21 goto user_exit
if errorlevel 20 goto uninstallation_completed
if errorlevel 22 goto services_stopped
if errorlevel 23 goto services_started
if errorlevel 1 goto installation_failed

echo.
echo Setup completed successfully.
set "INSTALL_EXIT_CODE=0"
goto finish

:uninstallation_completed
echo.
echo Laravel, queue, scheduler, Reverb, and HTTPS service uninstall completed. Application files and database were kept.
set "INSTALL_EXIT_CODE=0"
goto finish

:services_stopped
echo.
echo Laravel, queue, scheduler, Reverb, and HTTPS services stopped. Their PHP process instances were destroyed.
set "INSTALL_EXIT_CODE=0"
goto finish

:services_started
echo.
echo Installed Laravel, queue, scheduler, Reverb, and HTTPS services were started.
set "INSTALL_EXIT_CODE=0"
goto finish

:user_exit
echo.
echo Setup exited.
set "INSTALL_EXIT_CODE=0"
goto finish

:installation_failed
set "INSTALL_EXIT_CODE=%errorlevel%"
echo.
echo Setup, service installation, or SSL configuration failed. Review the error above.

:finish
pause
exit /b %INSTALL_EXIT_CODE%
