param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'

$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = [Security.Principal.WindowsPrincipal]::new($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Run this start script from an elevated PowerShell session.'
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

function Get-NssmPath {
    param([string] $ServiceName)

    $registration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'"
    if ($registration.PathName -match '^"([^"]+)"') {
        return $Matches[1]
    }
    if ($registration.PathName -match '^(\S+)') {
        return $Matches[1]
    }
    throw "Could not determine the NSSM executable for '$ServiceName'."
}

function Test-ServiceProjectScope {
    param([string] $ServiceName)

    $nssmPath = Get-NssmPath -ServiceName $ServiceName
    $appDirectory = (& $nssmPath get $ServiceName AppDirectory 2>$null | Out-String).Trim()
    if ($LASTEXITCODE -ne 0) {
        throw "Could not read AppDirectory for '$ServiceName'."
    }
    if ([string]::IsNullOrWhiteSpace($appDirectory)) {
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

foreach ($serviceName in $managedServiceNames) {
    $service = Get-Service -Name $serviceName -ErrorAction SilentlyContinue
    if ($null -eq $service) {
        Write-Host "Windows service '$serviceName' is not installed; skipping."
        continue
    }

    $registration = Get-CimInstance Win32_Service -Filter "Name='$serviceName'" -ErrorAction SilentlyContinue
    if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
        throw "Service '$serviceName' is not registered with NSSM. Refusing to start it."
    }
    if (-not (Test-ServiceProjectScope -ServiceName $serviceName)) {
        throw "Service '$serviceName' belongs outside this project root '$ProjectRoot'. Refusing to start it."
    }

    if ($service.Status -eq 'Stopped') {
        Start-Service -Name $serviceName
        $service = Get-Service -Name $serviceName
        $service.WaitForStatus(
            [System.ServiceProcess.ServiceControllerStatus]::Running,
            [TimeSpan]::FromSeconds(15)
        )
        Write-Host "Started Windows service '$serviceName'."
    } else {
        Write-Host "Windows service '$serviceName' is already $($service.Status)."
    }
}
