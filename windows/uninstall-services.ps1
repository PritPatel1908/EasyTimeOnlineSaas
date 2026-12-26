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
    function Test-AppDirectoryInProject {
        param(
            [string] $ServiceName,
            [string] $NssmPath
        )

        $appDirectory = (& $NssmPath get $ServiceName AppDirectory 2>$null | Out-String).Trim()
        if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($appDirectory)) {
            throw "Could not verify that service '$ServiceName' belongs to this project."
        }
        try {
            $resolvedAppDirectory = (Resolve-Path -LiteralPath $appDirectory -ErrorAction Stop).Path
        } catch {
            throw "Service '$ServiceName' has an invalid AppDirectory outside this project."
        }
        $normalizedRoot = $ProjectRoot.TrimEnd('\')
        $rootPrefix = $normalizedRoot + '\'
        $isInProject = (
            $resolvedAppDirectory.Equals($normalizedRoot, [System.StringComparison]::OrdinalIgnoreCase) -or
            $resolvedAppDirectory.StartsWith($rootPrefix, [System.StringComparison]::OrdinalIgnoreCase)
        )
        if (-not $isInProject) {
            throw "Service '$ServiceName' belongs outside project root '$ProjectRoot'. Refusing to uninstall it."
        }
    }

    & (Join-Path $PSScriptRoot 'stop-services.ps1') -ProjectRoot $ProjectRoot
    if (-not $?) {
        throw 'Failed to stop managed services and destroy their child processes.'
    }
    $httpsServiceName = 'EasyTimeCaddySSL'
    $reverbPort = $null
    $httpsService = Get-Service -Name $httpsServiceName -ErrorAction SilentlyContinue
    if ($null -ne $httpsService) {
        $httpsRegistration = Get-CimInstance Win32_Service -Filter "Name='$httpsServiceName'"
        if ($null -eq $httpsRegistration -or $httpsRegistration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$httpsServiceName' is not registered with NSSM. Inspect it manually instead of removing it."
        }
        if ($httpsRegistration.PathName -match '^"([^"]+)"') {
            $httpsNssmPath = $Matches[1]
        } elseif ($httpsRegistration.PathName -match '^(\S+)') {
            $httpsNssmPath = $Matches[1]
        } else {
            throw "Could not determine the NSSM executable for '$httpsServiceName'."
        }
        if (-not (Test-Path -LiteralPath $httpsNssmPath -PathType Leaf)) {
            throw "NSSM executable not found: $httpsNssmPath"
        }
        Test-AppDirectoryInProject -ServiceName $httpsServiceName -NssmPath $httpsNssmPath
    }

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
        Test-AppDirectoryInProject -ServiceName $ServiceName -NssmPath $nssmPath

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

    foreach ($managedServiceName in @(
        'EasyTimeCentralQueue',
        'EasyTimeTenantQueue',
        'EasyTimeScheduler',
        'EasyTimeReverb'
    )) {
        $managedService = Get-Service -Name $managedServiceName -ErrorAction SilentlyContinue
        if ($null -eq $managedService) {
            Write-Host "Windows service '$managedServiceName' is not installed."
            continue
        }

        $managedRegistration = Get-CimInstance Win32_Service -Filter "Name='$managedServiceName'"
        if ($null -eq $managedRegistration -or $managedRegistration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$managedServiceName' is not registered with NSSM. Inspect it manually instead of removing it."
        }
        if ($managedRegistration.PathName -match '^"([^"]+)"') {
            $managedNssmPath = $Matches[1]
        } elseif ($managedRegistration.PathName -match '^(\S+)') {
            $managedNssmPath = $Matches[1]
        } else {
            throw "Could not determine the NSSM executable for '$managedServiceName'."
        }
        if (-not (Test-Path -LiteralPath $managedNssmPath -PathType Leaf)) {
            throw "NSSM executable not found: $managedNssmPath"
        }
        Test-AppDirectoryInProject -ServiceName $managedServiceName -NssmPath $managedNssmPath

        if ($managedServiceName -eq 'EasyTimeReverb') {
            $parameters = & $managedNssmPath get $managedServiceName AppParameters
            if ($LASTEXITCODE -ne 0) {
                throw "Could not read the configuration for service '$managedServiceName'."
            }
            if ("$parameters" -notmatch '(?:^|\s)--port(?:=|\s+)(\d{1,5})(?:\s|$)') {
                throw "Could not determine the Reverb port for '$managedServiceName'; no changes were made."
            }
            $reverbPort = [int]$Matches[1]
            if ($reverbPort -lt 1 -or $reverbPort -gt 65535) {
                throw "Service '$managedServiceName' has an invalid Reverb port."
            }
        }

        if ($managedService.Status -ne 'Stopped') {
            Stop-Service -Name $managedServiceName -Force
            $managedService = Get-Service -Name $managedServiceName
            $managedService.WaitForStatus(
                [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                [TimeSpan]::FromSeconds(15)
            )
        }

        & $managedNssmPath remove $managedServiceName confirm
        if ($LASTEXITCODE -ne 0) {
            throw "NSSM failed to remove service '$managedServiceName' (exit code $LASTEXITCODE)."
        }
        if ($null -ne (Get-Service -Name $managedServiceName -ErrorAction SilentlyContinue)) {
            throw "Service '$managedServiceName' is still registered after the NSSM removal request."
        }
        Write-Host "Removed Windows service '$managedServiceName'."
    }

    if ($null -ne $httpsService) {
        if ($httpsService.Status -ne 'Stopped') {
            Stop-Service -Name $httpsServiceName -Force
            $httpsService = Get-Service -Name $httpsServiceName
            $httpsService.WaitForStatus(
                [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                [TimeSpan]::FromSeconds(15)
            )
        }
        & $httpsNssmPath remove $httpsServiceName confirm
        if ($LASTEXITCODE -ne 0) {
            throw "NSSM failed to remove service '$httpsServiceName' (exit code $LASTEXITCODE)."
        }
        if ($null -ne (Get-Service -Name $httpsServiceName -ErrorAction SilentlyContinue)) {
            throw "Service '$httpsServiceName' is still registered after the NSSM removal request."
        }
        Write-Host "Removed Windows service '$httpsServiceName'."
    }

    foreach ($taskName in @('EasyTimeLaravel-DailyLogRotation', 'EasyTimeServices-DailyLogRotation')) {
        $dailyLogTask = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
        if ($null -ne $dailyLogTask) {
            Unregister-ScheduledTask -TaskName $taskName -Confirm:$false
            Write-Host "Removed daily Windows service log maintenance task '$taskName'."
        }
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

    if ($null -eq $reverbPort) {
        $environmentPath = Join-Path $ProjectRoot '.env'
        if (Test-Path -LiteralPath $environmentPath -PathType Leaf) {
            $reverbEntries = @(Get-Content -LiteralPath $environmentPath |
                Where-Object { $_ -match '^\s*REVERB_SERVER_PORT\s*=' })
            if ($reverbEntries.Count -eq 0) {
                $reverbPort = 8080
            } elseif ($reverbEntries.Count -eq 1 -and
                $reverbEntries[0] -match '^\s*REVERB_SERVER_PORT\s*=\s*["'']?(\d{1,5})') {
                $candidatePort = [int]$Matches[1]
                if ($candidatePort -ge 1 -and $candidatePort -le 65535) {
                    $reverbPort = $candidatePort
                }
            }
        } else {
            $reverbPort = 8080
        }
    }
    if ($null -ne $reverbPort) {
        $reverbFirewallRule = @(Get-NetFirewallRule -DisplayName "EasyTime Reverb $reverbPort" -ErrorAction SilentlyContinue)
        if ($reverbFirewallRule.Count -gt 1) {
            throw "Multiple firewall rules use 'EasyTime Reverb $reverbPort'. Service removal completed; inspect those rules manually."
        }
        if ($reverbFirewallRule.Count -eq 1) {
            $reverbFirewallRule | Remove-NetFirewallRule
            Write-Host "Removed Windows Firewall rule 'EasyTime Reverb $reverbPort'."
        }
    } else {
        Write-Warning 'Could not determine the Reverb port, so no Reverb firewall rule was removed.'
    }

    $httpsPort = 8443
    $caddyConfigPath = Join-Path $ProjectRoot 'windows\Tools\Caddy\Caddyfile'
    if (Test-Path -LiteralPath $caddyConfigPath -PathType Leaf) {
        $caddyConfig = Get-Content -LiteralPath $caddyConfigPath -Raw
        if ($caddyConfig -match '(?m)^# EasyTimeOnlineSaas managed SSL configuration\s*$' -and
            $caddyConfig -match '(?m)^:(\d+)\s*\{') {
            $configuredPort = [int]$Matches[1]
            if ($configuredPort -ge 1 -and $configuredPort -le 65535 -and $configuredPort -notin @(80, 443)) {
                $httpsPort = $configuredPort
            }
        }
    }

    $httpsFirewallRule = @(Get-NetFirewallRule -DisplayName "EasyTime HTTPS $httpsPort" -ErrorAction SilentlyContinue)
    if ($httpsFirewallRule.Count -gt 1) {
        throw "Multiple firewall rules use 'EasyTime HTTPS $httpsPort'. Service removal completed; inspect those rules manually."
    }
    if ($httpsFirewallRule.Count -eq 1) {
        $httpsFirewallRule | Remove-NetFirewallRule
        Write-Host "Removed Windows Firewall rule 'EasyTime HTTPS $httpsPort'."
    }

    Write-Host 'Application files and database were kept.'
} catch {
    Write-Error $_
    exit 1
}
