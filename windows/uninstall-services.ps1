param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'
$ServiceName = 'EasyTimeLaravel'

try {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run this uninstaller from an elevated PowerShell session.'
    }

    $ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
    $service = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
    $appPort = $null

    if ($null -ne $service) {
        $registration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'"
        if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$ServiceName' is not registered with NSSM. Inspect it manually instead of removing it."
        }

        if ($registration.PathName -match '^"([^"]+)"') {
            $nssmPath = $Matches[1]
        } elseif ($registration.PathName -match '^(\S+)') {
            $nssmPath = $Matches[1]
        } else {
            throw "Could not determine the NSSM executable for '$ServiceName'."
        }
        if (-not (Test-Path -LiteralPath $nssmPath -PathType Leaf)) {
            throw "NSSM executable not found: $nssmPath"
        }

        $parameters = & $nssmPath get $ServiceName AppParameters
        if ($LASTEXITCODE -ne 0) {
            throw "Could not read the configuration for service '$ServiceName'."
        }
        if ("$parameters" -match '(?:^|\s)-S\s+0\.0\.0\.0:(\d{1,5})(?:\s|$)') {
            $appPort = [int]$Matches[1]
            if ($appPort -lt 1 -or $appPort -gt 65535) {
                throw "Service '$ServiceName' has an invalid application port."
            }
        } else {
            throw "Could not determine the application port for '$ServiceName'; no changes were made."
        }

        if ($service.Status -ne 'Stopped') {
            Stop-Service -Name $ServiceName -Force
            $service = Get-Service -Name $ServiceName
            $service.WaitForStatus(
                [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                [TimeSpan]::FromSeconds(15)
            )
        }

        & $nssmPath remove $ServiceName confirm
        if ($LASTEXITCODE -ne 0) {
            throw "NSSM failed to remove service '$ServiceName' (exit code $LASTEXITCODE)."
        }
        if ($null -ne (Get-Service -Name $ServiceName -ErrorAction SilentlyContinue)) {
            throw "Service '$ServiceName' is still registered after the NSSM removal request."
        }
        Write-Host "Removed Windows service '$ServiceName'."
    } else {
        $environmentPath = Join-Path $ProjectRoot '.env'
        if (Test-Path -LiteralPath $environmentPath -PathType Leaf) {
            $appUrlEntries = @(Get-Content -LiteralPath $environmentPath |
                Where-Object { $_ -match '^\s*APP_URL\s*=' })
            if ($appUrlEntries.Count -eq 1 -and
                $appUrlEntries[0] -match '^\s*APP_URL\s*=\s*["'']?([^"''\s#]+)') {
                $appUri = $null
                if ([System.Uri]::TryCreate($Matches[1], [System.UriKind]::Absolute, [ref]$appUri) -and
                    $appUri.Scheme -eq 'http') {
                    $appPort = $appUri.Port
                }
            }
        }
        Write-Host "Windows service '$ServiceName' is not installed."
    }

    $dailyLogTask = Get-ScheduledTask -TaskName 'EasyTimeLaravel-DailyLogRotation' -ErrorAction SilentlyContinue
    if ($null -ne $dailyLogTask) {
        Unregister-ScheduledTask -TaskName 'EasyTimeLaravel-DailyLogRotation' -Confirm:$false
        Write-Host 'Removed the daily Windows service log maintenance task.'
    }

    if ($null -ne $appPort) {
        $displayName = "EasyTime Laravel $appPort"
        $rules = @(Get-NetFirewallRule -DisplayName $displayName -ErrorAction SilentlyContinue)
        if ($rules.Count -gt 1) {
            throw "Multiple firewall rules use '$displayName'. Service removal completed; inspect those rules manually."
        }
        if ($rules.Count -eq 1) {
            $rules | Remove-NetFirewallRule
            Write-Host "Removed Windows Firewall rule '$displayName'."
        } else {
            Write-Host "No Windows Firewall rule named '$displayName' was found."
        }
    } else {
        Write-Warning 'Could not determine the application port, so no firewall rule was removed.'
    }

    Write-Host 'Application files and database were kept.'
} catch {
    Write-Error $_
    exit 1
}
