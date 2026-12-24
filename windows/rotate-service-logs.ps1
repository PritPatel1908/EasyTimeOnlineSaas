param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'
$ServiceName = 'EasyTimeLaravel'

try {
    $ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
    $logDirectory = Join-Path $ProjectRoot 'storage\logs\windows-service'
    $today = (Get-Date).Date

    $service = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
    if ($null -ne $service -and $service.Status -eq 'Running') {
        $registration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'"
        if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$ServiceName' is not registered with NSSM; daily log rotation cannot continue."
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

        & $nssmPath rotate $ServiceName
        if ($LASTEXITCODE -ne 0) {
            throw "NSSM could not rotate logs for '$ServiceName' (exit code $LASTEXITCODE)."
        }
    }

    if (Test-Path -LiteralPath $logDirectory -PathType Container) {
        $archivePattern = '^' + [regex]::Escape($ServiceName) + '\.(out|err)-\d{8}T\d{6}\.\d{3}\.log$'
        Get-ChildItem -LiteralPath $logDirectory -File |
            Where-Object { $_.Name -match $archivePattern -and $_.LastWriteTime.Date -lt $today } |
            Remove-Item -Force
    }
} catch {
    Write-Error $_
    exit 1
}
