param(
    [string] $CertificatePath,
    [string] $PrivateKeyPath,
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    [int] $HttpsPort = 8443,
    [switch] $UseHttpsPortParameter,
    [switch] $Interactive,
    [switch] $ReuseExisting
)

$ErrorActionPreference = 'Stop'
$ServiceName = 'EasyTimeCaddySSL'
$ManagedConfigMarker = '# EasyTimeOnlineSaas managed SSL configuration'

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
        [string[]] $Values
    )

    Invoke-Nssm (@('set', $ServiceName, $Name) + $Values)
}

function Read-HttpsPort {
    while ($true) {
        $rawPort = (Read-Host "HTTPS port [$HttpsPort] (ports 80 and 443 are reserved)").Trim()
        if ([string]::IsNullOrWhiteSpace($rawPort)) {
            return $HttpsPort
        }

        $port = 0
        if (-not [int]::TryParse($rawPort, [ref]$port) -or $port -lt 1 -or $port -gt 65535) {
            Write-Host 'Enter a port number from 1 through 65535.' -ForegroundColor Yellow
        } elseif ($port -in @(80, 443)) {
            Write-Host 'Ports 80 and 443 are reserved for your other project. Choose another port.' -ForegroundColor Yellow
        } else {
            return $port
        }
    }
}

function Ensure-HttpsFirewallRule {
    $displayName = "EasyTime HTTPS $HttpsPort"
    $rules = @(Get-NetFirewallRule -DisplayName $displayName -ErrorAction SilentlyContinue)
    if ($rules.Count -gt 1) {
        throw "Multiple Windows Firewall rules use the display name '$displayName'. Resolve them before configuring HTTPS."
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
            @($portFilter.LocalPort) -contains "$HttpsPort" -and
            @($addressFilter.LocalAddress) -contains 'Any' -and
            @($addressFilter.RemoteAddress) -contains 'Any'
        if (-not $isUsableRule) {
            throw "Firewall rule '$displayName' exists but does not allow TCP port $HttpsPort on all network profiles and addresses. Review it manually."
        }

        Write-Host "Using existing Windows Firewall rule: $displayName"
        return
    }

    [void](New-NetFirewallRule `
        -DisplayName $displayName `
        -Direction Inbound `
        -Protocol TCP `
        -LocalPort $HttpsPort `
        -Profile Any `
        -Action Allow)
    Write-Host "Created Windows Firewall rule for HTTPS on TCP port $HttpsPort."
}

function Remove-PreviousHttpsFirewallRule {
    param([int] $Port)

    if ($Port -eq $HttpsPort) {
        return
    }

    $displayName = "EasyTime HTTPS $Port"
    $rules = @(Get-NetFirewallRule -DisplayName $displayName -ErrorAction SilentlyContinue)
    if ($rules.Count -gt 1) {
        Write-Warning "Multiple firewall rules use '$displayName'; they were left unchanged."
        return
    }
    if ($rules.Count -eq 1) {
        $portFilter = $rules[0] | Get-NetFirewallPortFilter
        if (@($portFilter.LocalPort) -contains "$Port") {
            $rules | Remove-NetFirewallRule
            Write-Host "Removed the previous HTTPS firewall rule for TCP port $Port."
        } else {
            Write-Warning "Firewall rule '$displayName' does not match port $Port; it was left unchanged."
        }
    }
}

function Wait-ForHttpsListener {
    param([int] $TimeoutSeconds = 30)

    $deadline = [DateTime]::UtcNow.AddSeconds($TimeoutSeconds)
    while ([DateTime]::UtcNow -lt $deadline) {
        $service = Get-Service -Name $ServiceName -ErrorAction Stop
        if ($service.Status -eq 'Stopped') {
            return $false
        }

        $client = $null
        try {
            $client = [System.Net.Sockets.TcpClient]::new()
            $client.Connect([System.Net.IPAddress]::Loopback, $HttpsPort)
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

try {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run SSL configuration from Scripts\manage_services.bat or an elevated PowerShell session.'
    }

    $ProjectRoot = (Resolve-Path -LiteralPath $ProjectRoot).Path
    $caddyConfigPath = Join-Path $ProjectRoot 'windows\Tools\Caddy\Caddyfile'
    $previousHttpsPort = $null
    if (Test-Path -LiteralPath $caddyConfigPath -PathType Leaf) {
        $currentConfig = Get-Content -LiteralPath $caddyConfigPath -Raw
        if ($currentConfig -match [regex]::Escape($ManagedConfigMarker)) {
            $currentPortMatch = [regex]::Match($currentConfig, '(?m)^:(\d+)\s*\{')
            if ($currentPortMatch.Success) {
                $previousHttpsPort = [int]$currentPortMatch.Groups[1].Value
                if (-not $UseHttpsPortParameter) {
                    $HttpsPort = $previousHttpsPort
                }
            }
        }
    }

    if ($ReuseExisting) {
        $savedConfigPath = $caddyConfigPath
        $existingConfig = ''
        if (Test-Path -LiteralPath $caddyConfigPath -PathType Leaf) {
            $existingConfig = Get-Content -LiteralPath $caddyConfigPath -Raw
        }
        if ($existingConfig -notmatch [regex]::Escape($ManagedConfigMarker)) {
            $savedConfigPath = Join-Path $ProjectRoot 'storage\ssl\Caddyfile'
            if (-not (Test-Path -LiteralPath $savedConfigPath -PathType Leaf)) {
                throw 'No saved SSL certificate paths were found in the bundled or legacy Caddyfile.'
            }
            $existingConfig = Get-Content -LiteralPath $savedConfigPath -Raw
            Write-Host 'Migrating saved certificate paths from storage\ssl\Caddyfile.'
        } else {
            $savedPortMatch = [regex]::Match($existingConfig, '(?m)^:(\d+)\s*\{')
            if (-not $savedPortMatch.Success) {
                throw 'Could not read the HTTPS port from the managed Caddyfile.'
            }
            if (-not $UseHttpsPortParameter) {
                $HttpsPort = [int]$savedPortMatch.Groups[1].Value
            }
        }
        $certificateMatch = [regex]::Match($existingConfig, '(?m)^\s*tls\s+"([^"]+)"\s+"([^"]+)"\s*$')
        if (-not $certificateMatch.Success) {
            throw "Could not read certificate and private-key paths from $savedConfigPath."
        }
        $CertificatePath = $certificateMatch.Groups[1].Value
        $PrivateKeyPath = $certificateMatch.Groups[2].Value
    } elseif ($Interactive) {
        $HttpsPort = Read-HttpsPort
        $certificateFormat = ''
        while ($certificateFormat -notin @('1', '2')) {
            Write-Host ''
            Write-Host 'Choose the certificate file format:'
            Write-Host '  1. Single PEM certificate'
            Write-Host '  2. Full-chain PEM bundle (for example, fullchain.pem)'
            $certificateFormat = Read-Host 'Enter 1 or 2 (blank to cancel/skip)'
            if ([string]::IsNullOrWhiteSpace($certificateFormat)) {
                Write-Host 'SSL configuration was skipped; existing settings were not changed.'
                return
            }
        }

        if ($certificateFormat -eq '2') {
            $certificatePrompt = 'Full-chain PEM certificate path (for example, fullchain.pem)'
        } else {
            $certificatePrompt = 'PEM certificate file path'
        }
        $CertificatePath = (Read-Host "$certificatePrompt (blank to cancel/skip)").Trim().Trim('"')
        if ([string]::IsNullOrWhiteSpace($CertificatePath)) {
            Write-Host 'SSL configuration was skipped; existing settings were not changed.'
            return
        }
        $PrivateKeyPath = (Read-Host 'Matching SSL private key file path (.key/.pem)').Trim().Trim('"')
    }

    if ($HttpsPort -lt 1 -or $HttpsPort -gt 65535 -or $HttpsPort -in @(80, 443)) {
        throw 'HTTPS must use a port from 1 through 65535 other than ports 80 or 443.'
    }
    Write-Host "Caddy HTTPS will use TCP port $HttpsPort; ports 80 and 443 are not used."

    if ([string]::IsNullOrWhiteSpace($CertificatePath) -or
        [string]::IsNullOrWhiteSpace($PrivateKeyPath)) {
        throw 'Provide both an SSL certificate file path and a private key file path.'
    }

    $CertificatePath = (Resolve-Path -LiteralPath $CertificatePath -ErrorAction Stop).Path
    $PrivateKeyPath = (Resolve-Path -LiteralPath $PrivateKeyPath -ErrorAction Stop).Path
    if (-not (Test-Path -LiteralPath $CertificatePath -PathType Leaf)) {
        throw "SSL certificate file not found: $CertificatePath"
    }
    if (-not (Test-Path -LiteralPath $PrivateKeyPath -PathType Leaf)) {
        throw "SSL private key file not found: $PrivateKeyPath"
    }

    $environmentPath = Join-Path $ProjectRoot '.env'
    if (-not (Test-Path -LiteralPath $environmentPath -PathType Leaf)) {
        throw 'Could not find .env in the project root.'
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
        throw '.env APP_URL must be an absolute HTTP URL for the local Laravel service.'
    }

    $caddyPath = Join-Path $ProjectRoot 'windows\Tools\Caddy\caddy.exe'
    if (-not (Test-Path -LiteralPath $caddyPath -PathType Leaf)) {
        throw "Bundled Caddy executable not found: $caddyPath"
    }
    $nssmPath = Join-Path $ProjectRoot 'windows\Tools\nssm\win64\nssm.exe'
    if (-not (Test-Path -LiteralPath $nssmPath -PathType Leaf)) {
        throw "Bundled NSSM executable not found: $nssmPath"
    }
    $script:NssmPath = (Resolve-Path -LiteralPath $nssmPath).Path
    $caddyPath = (Resolve-Path -LiteralPath $caddyPath).Path

    $existingService = Get-Service -Name $ServiceName -ErrorAction SilentlyContinue
    if ($null -ne $existingService) {
        $registration = Get-CimInstance Win32_Service -Filter "Name='$ServiceName'"
        if ($null -eq $registration -or $registration.PathName -notmatch '(?i)nssm\.exe') {
            throw "Service '$ServiceName' is not registered with NSSM. Inspect it manually instead of replacing it."
        }
    }

    $logDirectory = Join-Path $ProjectRoot 'storage\logs\windows-service'
    $caddyDataDirectory = Join-Path $ProjectRoot 'storage\caddy'
    [void](New-Item -ItemType Directory -Path $logDirectory -Force)
    [void](New-Item -ItemType Directory -Path $caddyDataDirectory -Force)
    $pendingConfigPath = "$caddyConfigPath.pending"
    $certificateForCaddy = $CertificatePath.Replace('\', '/')
    $privateKeyForCaddy = $PrivateKeyPath.Replace('\', '/')
    $config = @(
        $ManagedConfigMarker
        '{'
        '    auto_https off'
        '    admin off'
        '}'
        ''
        ":$HttpsPort {"
        "    tls `"$certificateForCaddy`" `"$privateKeyForCaddy`""
        '    @reverb path /app/*'
        '    reverse_proxy @reverb 127.0.0.1:8080'
        "    reverse_proxy 127.0.0.1:$($appUri.Port)"
        '}'
    )
    [System.IO.File]::WriteAllLines($pendingConfigPath, $config, [System.Text.UTF8Encoding]::new($false))

    & $caddyPath validate --config $pendingConfigPath --adapter caddyfile
    if ($LASTEXITCODE -ne 0) {
        throw 'Caddy rejected the SSL configuration. Check that the certificate and private key match and are valid PEM files.'
    }

    $wasServiceRunning = $null -ne $existingService -and $existingService.Status -ne 'Stopped'
    if ($wasServiceRunning) {
        Stop-Service -Name $ServiceName -Force
        $existingService = Get-Service -Name $ServiceName
        $existingService.WaitForStatus(
            [System.ServiceProcess.ServiceControllerStatus]::Stopped,
            [TimeSpan]::FromSeconds(15)
        )
    }

    $portProbe = $null
    try {
        $portProbe = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $HttpsPort)
        $portProbe.Start()
    } catch [System.Net.Sockets.SocketException] {
        if ($wasServiceRunning) {
            Start-Service -Name $ServiceName
        }
        throw "HTTPS port $HttpsPort is already in use. Caddy never uses ports 80 or 443; free TCP port $HttpsPort before retrying."
    } finally {
        if ($null -ne $portProbe) {
            $portProbe.Stop()
        }
    }

    if ($null -eq $existingService) {
        Invoke-Nssm @('install', $ServiceName, $caddyPath)
        Set-NssmValue 'Start' @('SERVICE_DEMAND_START')
    }

    Move-Item -LiteralPath $pendingConfigPath -Destination $caddyConfigPath -Force
    Set-NssmValue 'ObjectName' @('NetworkService')
    Set-NssmValue 'Application' @($caddyPath)
    Set-NssmValue 'AppParameters' @('run --config windows\Tools\Caddy\Caddyfile --adapter caddyfile')
    Set-NssmValue 'AppDirectory' @($ProjectRoot)
    Set-NssmValue 'AppStdout' @(Join-Path $logDirectory "$ServiceName.out.log")
    Set-NssmValue 'AppStderr' @(Join-Path $logDirectory "$ServiceName.err.log")
    Set-NssmValue 'AppStdoutCreationDisposition' @('2')
    Set-NssmValue 'AppStderrCreationDisposition' @('2')
    Set-NssmValue 'AppRotateFiles' @('1')
    Set-NssmValue 'AppRotateOnline' @('1')
    Set-NssmValue 'AppRotateSeconds' @('0')
    Set-NssmValue 'AppRestartDelay' @('5000')
    Set-NssmValue 'AppExit' @('Default', 'Exit')
    Set-NssmValue 'AppEnvironmentExtra' @(
        "APPDATA=$caddyDataDirectory"
        "LOCALAPPDATA=$caddyDataDirectory"
    )

    Ensure-HttpsFirewallRule
    try {
        Start-Service -Name $ServiceName
    } catch {
        $startError = $_.Exception.Message
    }

    if (-not (Wait-ForHttpsListener)) {
        Stop-Service -Name $ServiceName -Force -ErrorAction SilentlyContinue
        throw "Caddy did not listen on HTTPS port $HttpsPort. Check storage\logs\windows-service\$ServiceName.err.log. Start-Service error: $startError"
    }

    if ($null -ne $previousHttpsPort) {
        Remove-PreviousHttpsFirewallRule $previousHttpsPort
    }
    Set-NssmValue 'AppExit' @('Default', 'Restart')
    Set-NssmValue 'Start' @('SERVICE_AUTO_START')
    Get-Service -Name $ServiceName
    Write-Host "HTTPS is configured on port $HttpsPort and proxies to the Laravel service at $($appUri.Authority)."
} catch {
    if ($pendingConfigPath -and (Test-Path -LiteralPath $pendingConfigPath)) {
        Remove-Item -LiteralPath $pendingConfigPath -Force
    }
    Write-Error $_
    exit 1
}
