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
if errorlevel 1 goto installation_failed

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0..\windows\install-services.ps1" -ProjectRoot "%~dp0.."
if errorlevel 1 goto installation_failed

echo.
echo Laravel service installation completed successfully.
set "INSTALL_EXIT_CODE=0"
goto finish

:uninstallation_completed
echo.
echo Laravel service uninstall completed. Application files and database were kept.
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
echo Setup or Laravel service installation failed. Review the error above.

:finish
pause
exit /b %INSTALL_EXIT_CODE%
