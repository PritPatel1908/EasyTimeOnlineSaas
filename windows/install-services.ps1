param(
    [string] $PhpPath,
    [string] $NssmPath,
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    [string[]] $Services
)

$ErrorActionPreference = 'Stop'
$ServiceName = 'EasyTimeLaravel'
$managedServiceNames = @(
    $ServiceName,
    'EasyTimeCentralQueue',
    'EasyTimeTenantQueue',
    'EasyTimeScheduler',
    'EasyTimeReverb'
)
$selectedServiceNames = @()
if ($null -eq $Services -or $Services.Count -eq 0) {
    $selectedServiceNames = $managedServiceNames
} else {
    foreach ($requestedService in $Services) {
        $normalizedService = "$requestedService".Trim()
        if ($managedServiceNames -notcontains $normalizedService) {
            throw "Unknown service '$normalizedService'. Valid services: $($managedServiceNames -join ', ')."
        }
        if ($selectedServiceNames -notcontains $normalizedService) {
            $selectedServiceNames += $normalizedService
        }
    }
}

function Invoke-Nssm {
    param([string[]] $Arguments)

    & $script:NssmPath @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "NSSM command failed: $($Arguments -join ' ') (exit code $LASTEXITCODE)."
    }
}

function Set-NssmValue {
    param(
        [string] $Name,
        [string[]] $Values,
        [string] $TargetServiceName = $script:ServiceName
    )

    $arguments = @('set', $TargetServiceName, $Name) + $Values
    Invoke-Nssm $arguments
}

function Ensure-ApplicationFirewallRule {
    param(
        [int] $Port,
        [string] $DisplayName = "EasyTime Laravel $Port"
    )

    $rules = @(Get-NetFirewallRule -DisplayName $DisplayName -ErrorAction SilentlyContinue)
    if ($rules.Count -gt 1) {
        throw "Multiple Windows Firewall rules use the display name '$DisplayName'. Resolve them before installing the service."
    }

    if ($rules.Count -eq 1) {
        $rule = $rules[0]
        $portFilter = $rule | Get-NetFirewallPortFilter
        $addressFilter = $rule | Get-NetFirewallAddressFilter
        $isUsableRule = $rule.Enabled -eq $true -and
            $rule.Action -eq 'Allow' -and
            $rule.Direction -eq 'Inbound' -and
            @($rule.Profile) -contains 'Any' -and
            @($portFilter.Protocol) -contains 'TCP' -and
            @($portFilter.LocalPort) -contains "$Port" -and
            @($addressFilter.LocalAddress) -contains 'Any' -and
            @($addressFilter.RemoteAddress) -contains 'Any'
        if (-not $isUsableRule) {
            throw "Firewall rule '$DisplayName' exists but does not allow this port on all network profiles and addresses. Review it manually."
        }

        Write-Host "Using existing Windows Firewall rule: $DisplayName"
        return
    }

    [void](New-NetFirewallRule `
        -DisplayName $DisplayName `
        -Direction Inbound `
        -Protocol TCP `
        -LocalPort $Port `
        -Profile Any `
        -Action Allow)
    Write-Host "Created Windows Firewall rule '$DisplayName' for TCP port $Port on all network profiles."
}

function Remove-ExpiredServiceLogs {
    param(
        [string[]] $Directories,
        [string[]] $ServiceNames
    )

    $today = (Get-Date).Date
    $servicePattern = ($ServiceNames | ForEach-Object { [regex]::Escape($_) }) -join '|'
    $archivePattern = '^(' + $servicePattern + ')\.(out|err)-\d{8}T\d{6}\.\d{3}\.log$'
    foreach ($directory in $Directories) {
        if (-not (Test-Path -LiteralPath $directory -PathType Container)) {
            continue
        }

        Get-ChildItem -LiteralPath $directory -File |
            Where-Object { $_.Name -match $archivePattern -and $_.LastWriteTime.Date -lt $today } |
            Remove-Item -Force
    }
}

function Register-DailyServiceLogTask {
    param([string] $ProjectRoot)

    $taskName = 'EasyTimeLaravel-DailyLogRotation'
    $scriptPath = Join-Path $PSScriptRoot 'rotate-service-logs.ps1'
    $powershellPath = Join-Path $PSHOME 'powershell.exe'
    $arguments = '-NoProfile -ExecutionPolicy Bypass -File "{0}" -ProjectRoot "{1}"' -f $scriptPath, $ProjectRoot
    $action = New-ScheduledTaskAction -Execute $powershellPath -Argument $arguments
    $trigger = New-ScheduledTaskTrigger -Daily -At ([datetime]::Today.AddDays(1).AddMinutes(5))
    $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest

    Register-ScheduledTask `
        -TaskName $taskName `
        -Action $action `
        -Trigger $trigger `
        -Principal $principal `
        -Description 'Rotate and remove expired EasyTime application service logs daily.' `
        -Force | Out-Null
    Write-Host "Registered daily Windows service log maintenance task '$taskName'."
}

function Install-ArtisanService {
    param(
        [string] $Name,
        [string] $Parameters,
        [string] $PhpPath,
        [string] $ProjectRoot,
        [string] $LogRoot,
        [string] $PhpDirectory,
        [string] $PhpIniPath
    )

    $service = Get-Service -Name $Name -ErrorAction SilentlyContinue
    if ($null -ne $service) {
        $registration = Get-CimInstance Win32_Service -Filter "Name='$Name'"
        if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$Name' is not registered with NSSM. Inspect it manually instead of replacing it."
        }

        if ($service.Status -ne 'Stopped') {
            Stop-Service -Name $Name -Force
            $service = Get-Service -Name $Name
            $service.WaitForStatus(
                [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                [TimeSpan]::FromSeconds(15)
            )
        }
        Write-Host "Updating existing '$Name' Artisan service."
    } else {
        Invoke-Nssm @('install', $Name, $PhpPath)
        Set-NssmValue 'Start' @('SERVICE_DEMAND_START') $Name
    }

    Set-NssmValue 'ObjectName' @('NetworkService') $Name
    Set-NssmValue 'Application' @($PhpPath) $Name
    Set-NssmValue 'AppParameters' @($Parameters) $Name
    Set-NssmValue 'AppDirectory' @($ProjectRoot) $Name
    Set-NssmValue 'AppStdout' @(Join-Path $LogRoot "$Name.out.log") $Name
    Set-NssmValue 'AppStderr' @(Join-Path $LogRoot "$Name.err.log") $Name
    Set-NssmValue 'AppStdoutCreationDisposition' @('2') $Name
    Set-NssmValue 'AppStderrCreationDisposition' @('2') $Name
    Set-NssmValue 'AppRotateFiles' @('1') $Name
    Set-NssmValue 'AppRotateOnline' @('1') $Name
    Set-NssmValue 'AppRotateSeconds' @('0') $Name
    Set-NssmValue 'AppRestartDelay' @('5000') $Name
    Set-NssmValue 'AppExit' @('Default', 'Restart') $Name
    Set-NssmValue 'AppStopMethodSkip' @('0') $Name
    Set-NssmValue 'AppStopMethodConsole' @('1500') $Name
    Set-NssmValue 'AppStopMethodWindow' @('1500') $Name
    Set-NssmValue 'AppStopMethodThreads' @('1500') $Name
    if (Test-Path -LiteralPath $PhpIniPath -PathType Leaf) {
        $machinePath = [Environment]::ExpandEnvironmentVariables(
            [Environment]::GetEnvironmentVariable('Path', 'Machine')
        )
        Set-NssmValue 'AppEnvironmentExtra' @(
            "PATH=$PhpDirectory;$machinePath"
            "PHPRC=$PhpIniPath"
        ) $Name
    }
    Set-NssmValue 'Start' @('SERVICE_AUTO_START') $Name
    Start-Service -Name $Name
    (Get-Service -Name $Name).WaitForStatus(
        [System.ServiceProcess.ServiceControllerStatus]::Running,
        [TimeSpan]::FromSeconds(15)
    )
    Get-Service -Name $Name
}

function Wait-ForTcpListener {
    param(
        [string] $Name = $script:ServiceName,
        [string] $Address = '127.0.0.1',
        [int] $Port,
        [int] $TimeoutSeconds = 90
    )

    $deadline = [DateTime]::UtcNow.AddSeconds($TimeoutSeconds)
    while ([DateTime]::UtcNow -lt $deadline) {
        $service = Get-Service -Name $Name -ErrorAction Stop
        if ($service.Status -eq 'Stopped') {
            return $false
        }

        $client = $null
        try {
            $client = [System.Net.Sockets.TcpClient]::new()
            $client.Connect($Address, $Port)
            if ($client.Connected) {
                return $true
            }
        } catch [System.Net.Sockets.SocketException] {
            Start-Sleep -Milliseconds 500
        } finally {
            if ($null -ne $client) {
                $client.Dispose()
            }
        }
    }

    return $false
}

function Get-EnvironmentValue {
    param(
        [string] $Path,
        [string] $Name,
        [string] $Default
    )

    $entries = @(Get-Content -LiteralPath $Path |
        Where-Object { $_ -match ('^\s*' + [regex]::Escape($Name) + '\s*=') })
    if ($entries.Count -gt 1) {
        throw ".env must not contain duplicate $Name values."
    }
    if ($entries.Count -eq 0) {
        return $Default
    }

    $value = ($entries[0] -replace '^\s*[^=]+\s*=\s*', '').Trim()
    if ($value.Length -ge 2 -and
        (($value.StartsWith('"') -and $value.EndsWith('"')) -or
            ($value.StartsWith("'") -and $value.EndsWith("'")))) {
        $value = $value.Substring(1, $value.Length - 2)
    }
    return $value
}

try {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run this installer from an elevated PowerShell session.'
    }

    $ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
    if ([string]::IsNullOrWhiteSpace($PhpPath)) {
        $PhpPath = (Get-Command php -ErrorAction Stop).Source
    }

    if ([string]::IsNullOrWhiteSpace($NssmPath)) {
        foreach ($candidate in @(
            (Join-Path $ProjectRoot 'windows\Tools\nssm\win64\nssm.exe'),
            (Join-Path $ProjectRoot 'windows\Tools\nssm\win32\nssm.exe'),
            'C:\Tools\nssm\win64\nssm.exe',
            'C:\Tools\nssm\nssm.exe'
        )) {
            if (Test-Path -LiteralPath $candidate -PathType Leaf) {
                $NssmPath = $candidate
                break
            }
        }

        if ([string]::IsNullOrWhiteSpace($NssmPath)) {
            $nssmCommand = Get-Command nssm.exe -ErrorAction SilentlyContinue
            if ($null -ne $nssmCommand) {
                $NssmPath = $nssmCommand.Source
            }
        }

        if ([string]::IsNullOrWhiteSpace($NssmPath)) {
            $NssmPath = (Read-Host 'Enter the full path to nssm.exe').Trim().Trim('"')
        }
    }

    $PhpPath = (Resolve-Path -LiteralPath $PhpPath).Path
    $NssmPath = (Resolve-Path -LiteralPath $NssmPath).Path
    $script:NssmPath = $NssmPath

    $artisanPath = Join-Path $ProjectRoot 'artisan'
    $environmentPath = Join-Path $ProjectRoot '.env'
    foreach ($requiredPath in @($artisanPath, $environmentPath)) {
        if (-not (Test-Path -LiteralPath $requiredPath -PathType Leaf)) {
            throw "Required project file not found: $requiredPath"
        }
    }

    $appUrlEntries = @(Get-Content -LiteralPath $environmentPath |
        Where-Object { $_ -match '^\s*APP_URL\s*=' })
    if ($appUrlEntries.Count -ne 1 -or
        $appUrlEntries[0] -notmatch '^\s*APP_URL\s*=\s*["'']?([^"''\s#]+)') {
        throw '.env must contain exactly one valid APP_URL value.'
    }

    $appUri = $null
    if (-not [System.Uri]::TryCreate($Matches[1], [System.UriKind]::Absolute, [ref]$appUri) -or
        $appUri.Scheme -ne 'http') {
        throw '.env APP_URL must be an absolute HTTP URL; the PHP built-in server does not provide HTTPS.'
    }
    $appPort = $appUri.Port
    if ($appPort -lt 1 -or $appPort -gt 65535) {
        throw '.env APP_URL must use a valid application server port.'
    }

    $applicationLogRoot = Join-Path $ProjectRoot 'storage\logs'
    $logRoot = Join-Path $applicationLogRoot 'windows-service'
    [void](New-Item -ItemType Directory -Path $logRoot -Force)
    $phpDirectory = Split-Path -Parent $PhpPath
    $phpIniPath = Join-Path $phpDirectory 'php.ini'

    if ($selectedServiceNames -contains $ServiceName) {
        $existingService = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
        if ($null -ne $existingService) {
            $serviceRegistration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'"
            if ($null -eq $serviceRegistration -or
                $serviceRegistration.PathName -notmatch '(?i)nssm\.exe') {
                throw "Service '$ServiceName' is not registered with NSSM. Inspect it manually instead of replacing it."
            }

            if ($existingService.Status -ne 'Stopped') {
                Stop-Service -Name $ServiceName -Force
                $existingService = Get-Service -Name $ServiceName
                $existingService.WaitForStatus(
                    [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                    [TimeSpan]::FromSeconds(15)
                )
            }

            Set-NssmValue 'Start' @('SERVICE_DEMAND_START')
            Write-Host "Keeping the existing '$ServiceName' service registration and updating it in place."
        }

        $listener = $null
        try {
            $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $appPort)
            $listener.Start()
        } catch [System.Net.Sockets.SocketException] {
            throw "Port $appPort is already in use. Update APP_URL or stop the other listener before installing the service."
        } finally {
            if ($null -ne $listener) {
                $listener.Stop()
            }
        }

        $publicDirectory = Join-Path $ProjectRoot 'public'
        $projectRouter = Join-Path $ProjectRoot 'server.php'
        if (Test-Path -LiteralPath $projectRouter -PathType Leaf) {
            $serverRouter = $projectRouter
            $serverRouterArgument = '..\server.php'
        } else {
            $serverRouter = Join-Path $ProjectRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
            $serverRouterArgument = '..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
        }
        if (-not (Test-Path -LiteralPath $publicDirectory -PathType Container) -or
            -not (Test-Path -LiteralPath $serverRouter -PathType Leaf)) {
            throw 'Laravel public directory or built-in server router was not found.'
        }

        if ($null -eq $existingService) {
            Invoke-Nssm @('install', $ServiceName, $PhpPath)
            Set-NssmValue 'Start' @('SERVICE_DEMAND_START')
        }

        $parameterString = "-S 0.0.0.0:$appPort $serverRouterArgument"
        Set-NssmValue 'ObjectName' @('NetworkService')
        Set-NssmValue 'Application' @($PhpPath)
        Set-NssmValue 'AppParameters' @($parameterString)
        Set-NssmValue 'AppDirectory' @($publicDirectory)
        Set-NssmValue 'AppStdout' @(Join-Path $logRoot "$ServiceName.out.log")
        Set-NssmValue 'AppStderr' @(Join-Path $logRoot "$ServiceName.err.log")
        Set-NssmValue 'AppStdoutCreationDisposition' @('2')
        Set-NssmValue 'AppStderrCreationDisposition' @('2')
        Set-NssmValue 'AppRotateFiles' @('1')
        Set-NssmValue 'AppRotateOnline' @('1')
        Set-NssmValue 'AppRotateSeconds' @('0')
        Set-NssmValue 'AppRestartDelay' @('5000')
        Set-NssmValue 'AppStopMethodSkip' @('0')
        Set-NssmValue 'AppStopMethodConsole' @('1500')
        Set-NssmValue 'AppStopMethodWindow' @('1500')
        Set-NssmValue 'AppStopMethodThreads' @('1500')
        Set-NssmValue 'AppExit' @('Default', 'Exit')
        Invoke-Nssm @('reset', $ServiceName, 'AppNoConsole')
        if (Test-Path -LiteralPath $phpIniPath -PathType Leaf) {
            $machinePath = [Environment]::ExpandEnvironmentVariables(
                [Environment]::GetEnvironmentVariable('Path', 'Machine')
            )
            Set-NssmValue 'AppEnvironmentExtra' @(
                "PATH=$phpDirectory;$machinePath"
                "PHPRC=$phpIniPath"
            )
        }

        Ensure-ApplicationFirewallRule $appPort

        $startError = $null
        try {
            Start-Service -Name $ServiceName
        } catch {
            $startError = $_.Exception.Message
        }

        if (-not (Wait-ForTcpListener -Name $ServiceName -Port $appPort)) {
            Stop-Service -Name $ServiceName -Force -ErrorAction SilentlyContinue
            throw "Service '$ServiceName' did not listen on port $appPort. Check storage\logs\windows-service\$ServiceName.out.log and storage\logs\windows-service\$ServiceName.err.log. Start-Service error: $startError"
        }

        Set-NssmValue 'AppExit' @('Default', 'Restart')
        Set-NssmValue 'Start' @('SERVICE_AUTO_START')

        Get-Service -Name $ServiceName
        Write-Host "Laravel service listens on 0.0.0.0:$appPort. Use the server's reachable IP or hostname."
    }

    if ($selectedServiceNames -contains 'EasyTimeCentralQueue') {
        Install-ArtisanService `
            -Name 'EasyTimeCentralQueue' `
            -Parameters 'artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=3600' `
            -PhpPath $PhpPath `
            -ProjectRoot $ProjectRoot `
            -LogRoot $logRoot `
            -PhpDirectory $phpDirectory `
            -PhpIniPath $phpIniPath
    }
    if ($selectedServiceNames -contains 'EasyTimeTenantQueue') {
        Install-ArtisanService `
            -Name 'EasyTimeTenantQueue' `
            -Parameters 'artisan queue:tenant-autoscale' `
            -PhpPath $PhpPath `
            -ProjectRoot $ProjectRoot `
            -LogRoot $logRoot `
            -PhpDirectory $phpDirectory `
            -PhpIniPath $phpIniPath
    }

    if ($selectedServiceNames -contains 'EasyTimeScheduler') {
        Install-ArtisanService `
            -Name 'EasyTimeScheduler' `
            -Parameters 'artisan schedule:work' `
            -PhpPath $PhpPath `
            -ProjectRoot $ProjectRoot `
            -LogRoot $logRoot `
            -PhpDirectory $phpDirectory `
            -PhpIniPath $phpIniPath
    }

    if ($selectedServiceNames -contains 'EasyTimeReverb') {
        $reverbPortValue = Get-EnvironmentValue $environmentPath 'REVERB_SERVER_PORT' '8080'
        $reverbPort = 0
        if (-not [int]::TryParse($reverbPortValue, [ref]$reverbPort) -or $reverbPort -lt 1 -or $reverbPort -gt 65535) {
            throw '.env REVERB_SERVER_PORT must be a port number from 1 through 65535.'
        }
        if ($reverbPort -eq $appPort) {
            throw 'REVERB_SERVER_PORT must differ from the APP_URL port.'
        }
        $reverbHost = Get-EnvironmentValue $environmentPath 'REVERB_SERVER_HOST' '0.0.0.0'
        if ([string]::IsNullOrWhiteSpace($reverbHost) -or $reverbHost -notmatch '^[A-Za-z0-9.:-]+$') {
            throw '.env REVERB_SERVER_HOST must be a valid host name or IP address without spaces.'
        }
        $existingReverbService = Get-Service -Name 'EasyTimeReverb' -ErrorAction SilentlyContinue
        if ($null -ne $existingReverbService) {
            $reverbRegistration = Get-CimInstance Win32_Service -Filter "Name='EasyTimeReverb'"
            if ($null -eq $reverbRegistration -or $reverbRegistration.PathName -notmatch '(?i)nssm\.exe') {
                throw "Service 'EasyTimeReverb' is not registered with NSSM. Inspect it manually instead of replacing it."
            }
            if ($existingReverbService.Status -ne 'Stopped') {
                Stop-Service -Name 'EasyTimeReverb' -Force
                $existingReverbService = Get-Service -Name 'EasyTimeReverb'
                $existingReverbService.WaitForStatus(
                    [System.ServiceProcess.ServiceControllerStatus]::Stopped,
                    [TimeSpan]::FromSeconds(15)
                )
            }
        }
        $reverbListener = $null
        try {
            $reverbListener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $reverbPort)
            $reverbListener.Start()
        } catch [System.Net.Sockets.SocketException] {
            throw "Reverb port $reverbPort is already in use. Update REVERB_SERVER_PORT or stop the other listener before installing the service."
        } finally {
            if ($null -ne $reverbListener) {
                $reverbListener.Stop()
            }
        }
        Install-ArtisanService `
            -Name 'EasyTimeReverb' `
            -Parameters "artisan reverb:start --host=$reverbHost --port=$reverbPort" `
            -PhpPath $PhpPath `
            -ProjectRoot $ProjectRoot `
            -LogRoot $logRoot `
            -PhpDirectory $phpDirectory `
            -PhpIniPath $phpIniPath
        Ensure-ApplicationFirewallRule $reverbPort "EasyTime Reverb $reverbPort"
        $reverbCheckAddress = if ($reverbHost -eq '0.0.0.0') {
            '127.0.0.1'
        } elseif ($reverbHost -eq '::') {
            '::1'
        } else {
            $reverbHost
        }
        if (-not (Wait-ForTcpListener -Name 'EasyTimeReverb' -Address $reverbCheckAddress -Port $reverbPort)) {
            Set-NssmValue 'AppExit' @('Default', 'Exit') 'EasyTimeReverb'
            Set-NssmValue 'Start' @('SERVICE_DEMAND_START') 'EasyTimeReverb'
            Stop-Service -Name 'EasyTimeReverb' -Force -ErrorAction SilentlyContinue
            throw "Reverb service did not listen on port $reverbPort. Check storage\logs\windows-service\EasyTimeReverb.out.log and storage\logs\windows-service\EasyTimeReverb.err.log."
        }
    }

    Remove-ExpiredServiceLogs @($logRoot) @(
        $ServiceName,
        'EasyTimeCentralQueue',
        'EasyTimeTenantQueue',
        'EasyTimeScheduler',
        'EasyTimeReverb'
    )
    Register-DailyServiceLogTask $ProjectRoot
} catch {
    Write-Error $_
    exit 1
}
