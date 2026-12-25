param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'
$ServiceNames = @(
    'EasyTimeLaravel',
    'EasyTimeCentralQueue',
    'EasyTimeTenantQueue',
    'EasyTimeScheduler',
    'EasyTimeReverb'
)

try {
    $ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
    $logDirectory = Join-Path $ProjectRoot 'storage\logs\windows-service'
    $today = (Get-Date).Date

    foreach ($serviceName in $ServiceNames) {
        $service = Get-Service -Name $serviceName -ErrorAction SilentlyContinue
        if ($null -ne $service -and $service.Status -eq 'Running') {
            $registration = Get-CimInstance Win32_Service -Filter "Name='$serviceName'"
            if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
                throw "Service '$serviceName' is not registered with NSSM; daily log rotation cannot continue."
            }

            if ($registration.PathName -match '^"([^"]+)"') {
                $nssmPath = $Matches[1]
            } elseif ($registration.PathName -match '^(\S+)') {
                $nssmPath = $Matches[1]
            } else {
                throw "Could not determine the NSSM executable for '$serviceName'."
            }
            if (-not (Test-Path -LiteralPath $nssmPath -PathType Leaf)) {
                throw "NSSM executable not found: $nssmPath"
            }

            & $nssmPath rotate $serviceName
            if ($LASTEXITCODE -ne 0) {
                throw "NSSM could not rotate logs for '$serviceName' (exit code $LASTEXITCODE)."
            }
        }
    }

    if (Test-Path -LiteralPath $logDirectory -PathType Container) {
        $servicePattern = ($ServiceNames | ForEach-Object { [regex]::Escape($_) }) -join '|'
        $archivePattern = '^(' + $servicePattern + ')\.(out|err)-\d{8}T\d{6}\.\d{3}\.log$'
        Get-ChildItem -LiteralPath $logDirectory -File |
            Where-Object { $_.Name -match $archivePattern -and $_.LastWriteTime.Date -lt $today } |
            Remove-Item -Force
    }
} catch {
    Write-Error $_
    exit 1
}
