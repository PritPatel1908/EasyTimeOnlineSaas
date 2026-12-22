param(
    [string] $PhpPath,
    [string] $PhpCgiPath,
    [string] $CaddyPath,
    [string] $NssmPath,
    [string] $TlsCertificatePath,
    [string] $TlsPrivateKeyPath,
    [switch] $SkipExistingServices
)

$ErrorActionPreference = 'Stop'

function Resolve-ExecutablePath {
    param(
        [string] $ConfiguredPath,
        [string] $CommandName
    )

    if ($ConfiguredPath) {
        if (-not (Test-Path -LiteralPath $ConfiguredPath -PathType Leaf)) {
            throw "Executable not found: $ConfiguredPath"
        }

        return (Resolve-Path -LiteralPath $ConfiguredPath).Path
    }

    $command = Get-Command $CommandName -ErrorAction SilentlyContinue
    if (-not $command) {
        throw "Could not find $CommandName. Pass its path as a script parameter."
    }

    return $command.Source
}

function Invoke-Nssm {
    param([string[]] $Arguments)

    & $script:NssmPath @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "NSSM failed (exit code $LASTEXITCODE): $($Arguments -join ' ')"
    }
}

$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = New-Object Security.Principal.WindowsPrincipal($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Run this script from an elevated PowerShell window.'
}

$appRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$phpPath = Resolve-ExecutablePath $PhpPath 'php'
$phpDirectory = Split-Path -Parent $phpPath
$phpCgiPath = if ($PhpCgiPath) {
    Resolve-ExecutablePath $PhpCgiPath 'php-cgi'
} elseif (Test-Path -LiteralPath (Join-Path $phpDirectory 'php-cgi.exe') -PathType Leaf) {
    (Resolve-Path -LiteralPath (Join-Path $phpDirectory 'php-cgi.exe')).Path
} else {
    Resolve-ExecutablePath '' 'php-cgi'
}
$caddyPath = Resolve-ExecutablePath $CaddyPath 'caddy'
$script:NssmPath = Resolve-ExecutablePath $NssmPath 'nssm'

if (-not $TlsCertificatePath) {
    $TlsCertificatePath = Join-Path $appRoot 'ssl\_wildcard.easytimeonlinenew.in+3.pem'
}
if (-not $TlsPrivateKeyPath) {
    $TlsPrivateKeyPath = Join-Path $appRoot 'ssl\_wildcard.easytimeonlinenew.in+3-key.pem'
}
foreach ($file in @($TlsCertificatePath, $TlsPrivateKeyPath)) {
    if (-not (Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "Required TLS file not found: $file"
    }
}
$TlsCertificatePath = (Resolve-Path -LiteralPath $TlsCertificatePath).Path
$TlsPrivateKeyPath = (Resolve-Path -LiteralPath $TlsPrivateKeyPath).Path

$serviceNames = @(
    'EasyTimePhpFastCgi',
    'EasyTimeCaddy',
    'EasyTimeReverb',
    'EasyTimeQueueCentral',
    'EasyTimeQueueTenant',
    'EasyTimeScheduler'
)
$existingServiceNames = @()
foreach ($serviceName in $serviceNames) {
    if (Get-Service -Name $serviceName -ErrorAction SilentlyContinue) {
        $existingServiceNames += $serviceName
        if (-not $SkipExistingServices) {
            throw "Service already exists: $serviceName. Remove or update it before installing, or rerun with -SkipExistingServices to leave it unchanged."
        }
    }
}

$logDirectory = Join-Path $appRoot 'storage\logs'
if (-not (Test-Path -LiteralPath $logDirectory -PathType Container)) {
    New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
}

$caddyConfig = Join-Path $appRoot 'windows\Caddyfile'
$services = @(
    @{
        Name = 'EasyTimePhpFastCgi'
        Application = $phpCgiPath
        Arguments = '-b 127.0.0.1:9000'
        Directory = $phpDirectory
    },
    @{
        Name = 'EasyTimeCaddy'
        Application = $caddyPath
        Arguments = "run --config `"$caddyConfig`" --adapter caddyfile"
        Directory = $appRoot
    },
    @{
        Name = 'EasyTimeReverb'
        Application = $phpPath
        Arguments = 'artisan reverb:start --host=127.0.0.1 --port=8080'
        Directory = $appRoot
    },
    @{
        Name = 'EasyTimeQueueCentral'
        Application = $phpPath
        Arguments = 'artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=3600'
        Directory = $appRoot
    },
    @{
        Name = 'EasyTimeQueueTenant'
        Application = $phpPath
        Arguments = 'artisan queue:work database_tenant --queue=tenant,notifications,import,export,activity-log,processing,low --sleep=3 --tries=3 --timeout=3600'
        Directory = $appRoot
    },
    @{
        Name = 'EasyTimeScheduler'
        Application = $phpPath
        Arguments = 'artisan schedule:work'
        Directory = $appRoot
    }
)
$servicesToInstall = @($services | Where-Object { $existingServiceNames -notcontains $_.Name })

foreach ($serviceName in $existingServiceNames) {
    Write-Output "Skipping existing service without changes: $serviceName"
}

foreach ($service in $servicesToInstall) {
    Invoke-Nssm @('install', $service.Name, $service.Application, $service.Arguments)
    Invoke-Nssm @('set', $service.Name, 'AppDirectory', $service.Directory)
    Invoke-Nssm @('set', $service.Name, 'Start', 'SERVICE_AUTO_START')
    Invoke-Nssm @('set', $service.Name, 'AppNoConsole', '1')

    $stdoutPath = Join-Path $logDirectory "$($service.Name).out.log"
    $stderrPath = Join-Path $logDirectory "$($service.Name).err.log"
    Invoke-Nssm @('set', $service.Name, 'AppStdout', $stdoutPath)
    Invoke-Nssm @('set', $service.Name, 'AppStderr', $stderrPath)
    Invoke-Nssm @('set', $service.Name, 'AppRotateFiles', '1')
    Invoke-Nssm @('set', $service.Name, 'AppRotateOnline', '1')
    Invoke-Nssm @('set', $service.Name, 'AppRotateBytes', '10485760')
}

$appRootForCaddy = $appRoot.Replace('\', '/')
$certificatePathForCaddy = $TlsCertificatePath.Replace('\', '/')
$privateKeyPathForCaddy = $TlsPrivateKeyPath.Replace('\', '/')
if ($servicesToInstall.Name -contains 'EasyTimeCaddy') {
    Invoke-Nssm @(
        'set',
        'EasyTimeCaddy',
        'AppEnvironmentExtra',
        "APP_ROOT=$appRootForCaddy",
        "TLS_CERT_FILE=$certificatePathForCaddy",
        "TLS_KEY_FILE=$privateKeyPathForCaddy"
    )
    Invoke-Nssm @('set', 'EasyTimeCaddy', 'DependOnService', 'EasyTimePhpFastCgi')
}

foreach ($service in $servicesToInstall) {
    Invoke-Nssm @('start', $service.Name)
}

Write-Output 'EasyTime services:'
$serviceNames | ForEach-Object {
    Get-Service -Name $_ | Select-Object Name, Status
}
