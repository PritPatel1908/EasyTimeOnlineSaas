param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'

$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = [Security.Principal.WindowsPrincipal]::new($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Run this stop script from an elevated PowerShell session.'
}

$ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
$managedServiceNames = @(
    'EasyTimeLaravel',
    'EasyTimeCentralQueue',
    'EasyTimeTenantQueue',
    'EasyTimeScheduler',
    'EasyTimeReverb',
    'EasyTimeCaddySSL'
)

function Test-ServiceProjectScope {
    param([string] $ServiceName)

    $registration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'" -ErrorAction SilentlyContinue
    if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
        return $false
    }
    if ($registration.PathName -match '^"([^"]+)"') {
        $nssmPath = $Matches[1]
    } elseif ($registration.PathName -match '^(\S+)') {
        $nssmPath = $Matches[1]
    } else {
        return $false
    }

    $appDirectory = (& $nssmPath get $ServiceName AppDirectory 2>$null | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($appDirectory)) {
        return $false
    }
    try {
        $resolvedAppDirectory = (Resolve-Path -LiteralPath $appDirectory -ErrorAction Stop).Path
    } catch {
        return $false
    }

    $normalizedRoot = $ProjectRoot.TrimEnd('\')
    $rootPrefix = $normalizedRoot + '\'
    return (
        $resolvedAppDirectory.Equals($normalizedRoot, [System.StringComparison]::OrdinalIgnoreCase) -or
        $resolvedAppDirectory.StartsWith($rootPrefix, [System.StringComparison]::OrdinalIgnoreCase)
    )
}

function Get-ProcessTreeIds {
    param([int] $RootProcessId)

    $allProcesses = @(Get-CimInstance Win32_Process -ErrorAction SilentlyContinue)
    $found = [System.Collections.Generic.HashSet[int]]::new()
    $pending = [System.Collections.Generic.Queue[int]]::new()
    [void]$pending.Enqueue($RootProcessId)

    while ($pending.Count -gt 0) {
        $parentId = $pending.Dequeue()
        [void]$found.Add($parentId)
        foreach ($process in $allProcesses) {
            if ($process.ParentProcessId -eq $parentId -and $found.Add([int]$process.ProcessId)) {
                $pending.Enqueue([int]$process.ProcessId)
            }
        }
    }

    return @($found)
}

$processIdsToStop = [System.Collections.Generic.HashSet[int]]::new()

foreach ($serviceName in $managedServiceNames) {
    $service = Get-Service -Name $serviceName -ErrorAction SilentlyContinue
    if ($null -eq $service) {
        continue
    }
    if (-not (Test-ServiceProjectScope -ServiceName $serviceName)) {
        Write-Warning "Skipping '$serviceName': it does not belong to project root '$ProjectRoot'."
        continue
    }

    $registration = Get-CimInstance Win32_Service -Filter "Name='$serviceName'" -ErrorAction SilentlyContinue
    if ($null -ne $registration -and [int]$registration.ProcessId -gt 0) {
        foreach ($processId in @(Get-ProcessTreeIds -RootProcessId ([int]$registration.ProcessId))) {
            [void]$processIdsToStop.Add([int]$processId)
        }
    }

    if ($service.Status -ne 'Stopped') {
        Stop-Service -Name $serviceName -Force
        $service = Get-Service -Name $serviceName
        $service.WaitForStatus(
            [System.ServiceProcess.ServiceControllerStatus]::Stopped,
            [TimeSpan]::FromSeconds(15)
        )
    }

    Write-Host "Stopped Windows service '$serviceName'."
}

$normalizedProjectRoot = $ProjectRoot.TrimEnd('\')
$escapedProjectRoot = [regex]::Escape($normalizedProjectRoot)
$projectProcesses = @(Get-CimInstance Win32_Process -ErrorAction SilentlyContinue |
    Where-Object {
        $_.Name -match '(?i)^php(?:-cgi)?\.exe$' -and
        $_.CommandLine -and
        $_.CommandLine -match "(?i)$escapedProjectRoot"
    })

foreach ($process in $projectProcesses) {
    [void]$processIdsToStop.Add([int]$process.ProcessId)
}

foreach ($processId in $processIdsToStop) {
    $process = Get-Process -Id $processId -ErrorAction SilentlyContinue
    if ($null -ne $process) {
        Stop-Process -Id $processId -Force
        Write-Host "Destroyed process $processId ('$($process.ProcessName)')."
    }
}
