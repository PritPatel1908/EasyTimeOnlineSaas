param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $ProjectRoot

function Read-RequiredValue {
    param([string] $Prompt)

    while ($true) {
        $value = (Read-Host $Prompt).Trim()
        if ($value) {
            return $value
        }

        Write-Host 'A value is required.' -ForegroundColor Yellow
    }
}

function Read-DomainValue {
    param(
        [string] $Prompt,
        [string] $Default
    )

    while ($true) {
        $value = Read-Host "$Prompt [$Default]"
        if ([string]::IsNullOrWhiteSpace($value)) {
            $value = $Default
        }

        $labels = $value.Trim().Split('.')
        $valid = $value.Length -le 253 -and $labels.Count -gt 0
        foreach ($label in $labels) {
            if ($label.Length -gt 63 -or $label -notmatch '^[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?$') {
                $valid = $false
                break
            }
        }

        if ($valid) {
            return $value.Trim().ToLowerInvariant()
        }

        Write-Host 'Enter a domain name without a scheme, path, or port.' -ForegroundColor Yellow
    }
}

function Read-Port {
    param([string] $Prompt)

    while ($true) {
        $rawPort = Read-Host $Prompt
        $port = 0
        if ([int]::TryParse($rawPort, [ref]$port) -and $port -ge 1 -and $port -le 65535) {
            $listener = $null
            try {
                $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $port)
                $listener.Start()
                return $port
            } catch [System.Net.Sockets.SocketException] {
                Write-Host "Port $port is already in use. Enter another port." -ForegroundColor Yellow
            } finally {
                if ($null -ne $listener) {
                    $listener.Stop()
                }
            }
        } else {
            Write-Host 'Enter a port number from 1 through 65535.' -ForegroundColor Yellow
        }
    }
}

function Read-DatabasePort {
    while ($true) {
        $rawPort = Read-Host 'DB_PORT'
        $port = 0
        if ([int]::TryParse($rawPort, [ref]$port) -and $port -ge 1 -and $port -le 65535) {
            return $port
        }

        Write-Host 'Enter a database port number from 1 through 65535.' -ForegroundColor Yellow
    }
}

function Get-AutoServerIp {
    $interfaces = [System.Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces()
    foreach ($preferDefaultRoute in @($true, $false)) {
        foreach ($networkInterface in $interfaces) {
            if ($networkInterface.OperationalStatus -ne [System.Net.NetworkInformation.OperationalStatus]::Up -or
                $networkInterface.NetworkInterfaceType -eq [System.Net.NetworkInformation.NetworkInterfaceType]::Loopback) {
                continue
            }

            $properties = $networkInterface.GetIPProperties()
            $hasIPv4Gateway = $false
            foreach ($gateway in $properties.GatewayAddresses) {
                if ($gateway.Address.AddressFamily -eq [System.Net.Sockets.AddressFamily]::InterNetwork -and
                    -not $gateway.Address.Equals([System.Net.IPAddress]::Any)) {
                    $hasIPv4Gateway = $true
                    break
                }
            }

            if ($preferDefaultRoute -and -not $hasIPv4Gateway) {
                continue
            }

            foreach ($unicastAddress in $properties.UnicastAddresses) {
                $address = $unicastAddress.Address
                if ($address.AddressFamily -eq [System.Net.Sockets.AddressFamily]::InterNetwork -and
                    -not [System.Net.IPAddress]::IsLoopback($address) -and
                    -not $address.ToString().StartsWith('169.254.')) {
                    return $address
                }
            }
        }
    }

    throw 'Could not detect an active IPv4 address. Connect an active network interface and rerun setup.'
}

function ConvertTo-DotEnvValue {
    param([string] $Value)

    return '"' + $Value.Replace('\', '\\').Replace('"', '\"').Replace('$', '\$') + '"'
}

function Set-EnvironmentValues {
    param(
        [string] $Path,
        [System.Collections.IDictionary] $Values
    )

    $lines = [System.Collections.Generic.List[string]]::new()
    if (Test-Path -LiteralPath $Path) {
        foreach ($line in [System.IO.File]::ReadAllLines($Path)) {
            $lines.Add($line)
        }
    }

    foreach ($name in $Values.Keys) {
        $pattern = '^\s*#?\s*' + [regex]::Escape($name) + '\s*=.*$'
        $matchedIndexes = @()
        for ($index = 0; $index -lt $lines.Count; $index++) {
            if ($lines[$index] -match $pattern) {
                $matchedIndexes += $index
            }
        }

        if ($matchedIndexes.Count -gt 1) {
            throw "The environment template has duplicate $name entries."
        }

        $line = "$name=$($Values[$name])"
        if ($matchedIndexes.Count -eq 1) {
            $lines[$matchedIndexes[0]] = $line
        } else {
            $lines.Add($line)
        }
    }

    [System.IO.File]::WriteAllLines($Path, $lines, [System.Text.UTF8Encoding]::new($false))
}

function ConvertFrom-SecureInput {
    param([System.Security.SecureString] $Value)

    $pointer = [IntPtr]::Zero
    try {
        $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
    } finally {
        if ($pointer -ne [IntPtr]::Zero) {
            [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
        }
    }
}

function Read-ConfirmedPassword {
    param(
        [string] $Prompt,
        [int] $MinimumLength = 1
    )

    while ($true) {
        $first = Read-Host $Prompt -AsSecureString
        $second = Read-Host 'Confirm password' -AsSecureString
        $plainFirst = ConvertFrom-SecureInput $first
        $plainSecond = ConvertFrom-SecureInput $second

        if ($plainFirst.Length -lt $MinimumLength) {
            Write-Host "Password must contain at least $MinimumLength characters." -ForegroundColor Yellow
        } elseif ($plainFirst -cne $plainSecond) {
            Write-Host 'Passwords do not match.' -ForegroundColor Yellow
        } else {
            return $plainFirst
        }
    }
}

function Ensure-SqlServerDatabase {
    param(
        [string] $HostName,
        [int] $Port,
        [string] $Database,
        [string] $Username,
        [string] $Password
    )

    Add-Type -AssemblyName System.Data
    $builder = [System.Data.SqlClient.SqlConnectionStringBuilder]::new()
    $hostForConnection = $HostName
    $parsedHost = $null
    if ([System.Net.IPAddress]::TryParse($HostName, [ref]$parsedHost) -and
        $parsedHost.AddressFamily -eq [System.Net.Sockets.AddressFamily]::InterNetworkV6) {
        $hostForConnection = "[$HostName]"
    }
    $builder['Data Source'] = "tcp:$hostForConnection,$Port"
    $builder['Initial Catalog'] = 'master'
    $builder['User ID'] = $Username
    $builder['Password'] = $Password
    $builder['Connect Timeout'] = 15
    $connection = [System.Data.SqlClient.SqlConnection]::new($builder.ConnectionString)

    try {
        $connection.Open()
        $check = $connection.CreateCommand()
        $check.CommandText = 'SELECT DB_ID(@database)'
        [void]$check.Parameters.Add('@database', [System.Data.SqlDbType]::NVarChar, 128)
        $check.Parameters['@database'].Value = $Database
        $databaseId = $check.ExecuteScalar()
        $exists = $null -ne $databaseId -and -not [System.DBNull]::Value.Equals($databaseId)

        if (-not $exists) {
            $create = $connection.CreateCommand()
            $create.CommandText = "CREATE DATABASE [$Database]"
            [void]$create.ExecuteNonQuery()
            Write-Host "Created database '$Database'."
            return $true
        }

        return $false
    } finally {
        $connection.Dispose()
    }
}

function Invoke-Artisan {
    param([string[]] $Arguments)

    & $script:PhpPath.Source artisan @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "php artisan $($Arguments -join ' ') failed with exit code $LASTEXITCODE."
    }
}

try {
    $templatePath = Join-Path $ProjectRoot '.env.example'
    $environmentPath = Join-Path $ProjectRoot '.env'

    $mode = ''
    while ($mode -notin @('1', '2', '3', '4', '5', '6', '7', '8')) {
        Write-Host ''
        Write-Host 'Choose an action:'
        Write-Host '  1. Fresh installation'
        Write-Host '  2. Reinstallation (keep existing .env and database)'
        Write-Host '  3. Uninstall Laravel, queue, scheduler, Reverb, and HTTPS services (keep application and database)'
        Write-Host '  4. Configure/update SSL certificate'
        Write-Host '  5. Exit'
        Write-Host '  6. Stop all Laravel, queue, scheduler, Reverb, and HTTPS services'
        Write-Host '  7. Start all Laravel, queue, scheduler, Reverb, and HTTPS services'
        Write-Host '  8. Install selected services only'
        $mode = Read-Host 'Enter 1, 2, 3, 4, 5, 6, 7, or 8'
    }

    if ($mode -eq '5') {
        exit 21
    }

    if ($mode -eq '6') {
        & (Join-Path $ProjectRoot 'windows\stop-services.ps1') -ProjectRoot $ProjectRoot
        if (-not $?) {
            throw 'Service stop failed.'
        }

        exit 22
    }

    if ($mode -eq '7') {
        & (Join-Path $ProjectRoot 'windows\start-services.ps1') -ProjectRoot $ProjectRoot
        if (-not $?) {
            throw 'Service start failed.'
        }

        exit 23
    }

    if ($mode -eq '4') {
        & (Join-Path $ProjectRoot 'windows\configure-ssl.ps1') -ProjectRoot $ProjectRoot -Interactive
        if (-not $?) {
            throw 'SSL configuration failed.'
        }

        exit 0
    }

    if ($mode -eq '8') {
        if (-not (Test-Path -LiteralPath $environmentPath)) {
            throw 'Selected-service installation requires an existing .env file.'
        }

        Write-Host ''
        Write-Host 'Available services:'
        Write-Host '  1. Laravel application'
        Write-Host '  2. Central queue'
        Write-Host '  3. Tenant queue'
        Write-Host '  4. Scheduler'
        Write-Host '  5. Reverb'
        $selection = Read-Host 'Enter service numbers separated by commas (for example: 1,3,5)'
        $selectionMap = @{
            '1' = 'EasyTimeLaravel'
            '2' = 'EasyTimeCentralQueue'
            '3' = 'EasyTimeTenantQueue'
            '4' = 'EasyTimeScheduler'
            '5' = 'EasyTimeReverb'
        }
        $selectedServices = @(
            $selection.Split(',') |
                ForEach-Object { $_.Trim() } |
                Where-Object { $_ } |
                ForEach-Object {
                    if (-not $selectionMap.ContainsKey($_)) {
                        throw "Invalid service number '$_'. Use only 1 through 5."
                    }
                    $selectionMap[$_]
                } |
                Select-Object -Unique
        )

        if ($selectedServices.Count -eq 0) {
            throw 'Select at least one service.'
        }

        & (Join-Path $ProjectRoot 'windows\install-services.ps1') `
            -ProjectRoot $ProjectRoot `
            -Services $selectedServices
        if (-not $?) {
            throw 'Selected-service installation failed.'
        }

        exit 0
    }

    if ($mode -eq '3') {
        $confirmation = Read-Host 'Remove the Laravel, queue, scheduler, Reverb, and HTTPS services and their firewall rules? Application files and database will be kept. [y/N]'
        if ($confirmation -notmatch '^(y|yes)$') {
            Write-Host 'Uninstall cancelled.'
            exit 21
        }

        & (Join-Path $ProjectRoot 'windows\uninstall-services.ps1') -ProjectRoot $ProjectRoot
        if (-not $?) {
            throw 'Service uninstall failed.'
        }

        exit 20
    }

    if (-not (Test-Path -LiteralPath $templatePath)) {
        throw 'Could not find .env.example in the project root.'
    }

    $script:PhpPath = Get-Command php -ErrorAction Stop
    if ($mode -eq '1') {
        $appUrlIp = Get-AutoServerIp
        Write-Host 'Application service bind address: 0.0.0.0 (all IPv4 interfaces).'
        Write-Host "Using detected IP for APP_URL: $appUrlIp"
        $serverPort = Read-Port 'Application server port (must be free)'
        $ipForUrl = $appUrlIp.ToString()

        $centralDomain = Read-DomainValue 'CENTRAL_DOMAIN_LOCAL' 'admin.saas.test'
        $tenantLocalDomain = Read-DomainValue 'TENANT_BASE_DOMAIN_LOCAL' 'saas.test'
        $tenantProdDomain = Read-DomainValue 'TENANT_BASE_DOMAIN_PROD' 'myapp.com'

        $databaseChoice = ''
        while ($databaseChoice -notin @('1', '2')) {
            Write-Host ''
            Write-Host 'Choose central database:'
            Write-Host '  1. Microsoft SQL Server'
            Write-Host '  2. SQLite'
            $databaseChoice = Read-Host 'Enter 1 or 2'
        }

        $values = [ordered]@{
            'APP_URL' = ConvertTo-DotEnvValue "http://${ipForUrl}:$serverPort"
            'CENTRAL_DOMAIN_LOCAL' = ConvertTo-DotEnvValue $centralDomain
            'TENANT_BASE_DOMAIN_LOCAL' = ConvertTo-DotEnvValue $tenantLocalDomain
            'TENANT_BASE_DOMAIN_PROD' = ConvertTo-DotEnvValue $tenantProdDomain
            'CENTRAL_ADMIN_NAME' = ConvertTo-DotEnvValue (Read-RequiredValue 'Central administrator name')
        }

        $adminEmail = Read-RequiredValue 'Central administrator email'
        try {
            [void][System.Net.Mail.MailAddress]::new($adminEmail)
        } catch {
            throw 'Enter a valid email address for the central administrator.'
        }
        $values['CENTRAL_ADMIN_EMAIL'] = ConvertTo-DotEnvValue $adminEmail
        $values['CENTRAL_ADMIN_PASSWORD'] = ConvertTo-DotEnvValue (Read-ConfirmedPassword 'Central administrator password')

        if ($databaseChoice -eq '1') {
            $hostName = Read-RequiredValue 'DB_HOST'
            $databasePort = Read-DatabasePort
            $databaseName = Read-RequiredValue 'DB_DATABASE'
            if ($databaseName -notmatch '^[A-Za-z0-9_]{1,128}$') {
                throw 'DB_DATABASE must contain only letters, numbers, or underscores (up to 128 characters).'
            }
            $databaseUsername = Read-RequiredValue 'DB_USERNAME'
            $databasePassword = Read-ConfirmedPassword 'DB_PASSWORD'

            $values['DB_CONNECTION'] = 'sqlsrv'
            $values['DB_HOST'] = ConvertTo-DotEnvValue $hostName
            $values['DB_PORT'] = "$databasePort"
            $values['DB_DATABASE'] = ConvertTo-DotEnvValue $databaseName
            $values['DB_USERNAME'] = ConvertTo-DotEnvValue $databaseUsername
            $values['DB_PASSWORD'] = ConvertTo-DotEnvValue $databasePassword
        } else {
            $values['DB_CONNECTION'] = 'sqlite'
            $values['DB_SQLITE_DATABASE'] = ConvertTo-DotEnvValue 'database/database.sqlite'
        }

        if (Test-Path -LiteralPath $environmentPath) {
            $backupPath = "$environmentPath.backup-$(Get-Date -Format 'yyyyMMdd-HHmmss')"
            Copy-Item -LiteralPath $environmentPath -Destination $backupPath
            Write-Host "Saved the previous .env as $([System.IO.Path]::GetFileName($backupPath))."
        }
        Copy-Item -LiteralPath $templatePath -Destination $environmentPath -Force
        Set-EnvironmentValues $environmentPath $values

        Invoke-Artisan @('config:clear')
        Invoke-Artisan @('key:generate', '--force')

        if ($databaseChoice -eq '1') {
            $databaseCreated = Ensure-SqlServerDatabase $hostName $databasePort $databaseName $databaseUsername $databasePassword
            if (-not $databaseCreated) {
                $continueExisting = Read-Host "Database '$databaseName' already exists. Its data will be preserved. Continue migrations and seeding? [y/N]"
                if ($continueExisting -notmatch '^(y|yes)$') {
                    throw 'Setup stopped; the existing database was not changed.'
                }
            }
        } else {
            $sqlitePath = Join-Path $ProjectRoot 'database\database.sqlite'
            if ((Test-Path -LiteralPath $sqlitePath) -and (Get-Item -LiteralPath $sqlitePath).Length -gt 0) {
                $continueExisting = Read-Host 'The SQLite database file already contains data. Keep it and continue? [y/N]'
                if ($continueExisting -notmatch '^(y|yes)$') {
                    throw 'Setup stopped; the existing SQLite database was not changed.'
                }
            } elseif (-not (Test-Path -LiteralPath $sqlitePath)) {
                [void](New-Item -ItemType File -Path $sqlitePath)
            }
        }
    } elseif (-not (Test-Path -LiteralPath $environmentPath)) {
        throw 'Reinstallation requires an existing .env file. Choose fresh installation if this is a new setup.'
    } else {
        Write-Host 'Existing .env and database settings will be preserved.'
        Invoke-Artisan @('config:clear')
    }

    Invoke-Artisan @('migrate', '--force')
    Invoke-Artisan @('db:seed', '--force')

    if ($mode -eq '1') {
        $values['CENTRAL_ADMIN_PASSWORD'] = '""'
        Set-EnvironmentValues $environmentPath $values
        Invoke-Artisan @('config:clear')
    }

    & (Join-Path $ProjectRoot 'windows\install-services.ps1') -ProjectRoot $ProjectRoot
    if (-not $?) {
        throw 'Laravel service installation failed.'
    }

    $caddyConfigPath = Join-Path $ProjectRoot 'windows\Tools\Caddy\Caddyfile'
    $hasManagedSslConfiguration = (Test-Path -LiteralPath $caddyConfigPath -PathType Leaf) -and
        (Get-Content -LiteralPath $caddyConfigPath -Raw).Contains('# EasyTimeOnlineSaas managed SSL configuration')
    $legacyCaddyConfigPath = Join-Path $ProjectRoot 'storage\ssl\Caddyfile'
    $hasLegacySslConfiguration = $false
    if (Test-Path -LiteralPath $legacyCaddyConfigPath -PathType Leaf) {
        $legacyConfig = Get-Content -LiteralPath $legacyCaddyConfigPath -Raw
        $hasLegacySslConfiguration = $legacyConfig -match '(?m)^\s*tls\s+"[^"]+"\s+"[^"]+"\s*$'
    }
    $hasExistingSslService = $null -ne (Get-Service -Name 'EasyTimeCaddySSL' -ErrorAction SilentlyContinue)
    if ($hasManagedSslConfiguration -or $hasLegacySslConfiguration -or $hasExistingSslService) {
        Write-Host 'Reusing saved SSL certificate paths and starting the Caddy HTTPS service.'
        & (Join-Path $ProjectRoot 'windows\configure-ssl.ps1') -ProjectRoot $ProjectRoot -ReuseExisting
        if (-not $?) {
            throw 'Saved SSL configuration could not be restarted.'
        }
    } elseif ($mode -eq '1') {
        Write-Host ''
        Write-Host 'Optional HTTPS setup: provide an SSL certificate and its private key.'
        & (Join-Path $ProjectRoot 'windows\configure-ssl.ps1') -ProjectRoot $ProjectRoot -Interactive
        if (-not $?) {
            throw 'SSL configuration failed.'
        }
    }

    Write-Host ''
    Write-Host 'Installation setup completed successfully, including Laravel, queue, scheduler, and Reverb services.' -ForegroundColor Green
} catch {
    Write-Error $_
    exit 1
}
