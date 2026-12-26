param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    [ValidateSet('1', '2', '3', '4', '5', '6', '7')]
    [string] $Mode,
    [int] $ServerPort = 0,
    [string] $CentralDomain = 'admin.saas.test',
    [string] $TenantLocalDomain = 'saas.test',
    [string] $TenantProdDomain = 'myapp.com',
    [string] $AdminName,
    [string] $AdminEmail,
    [string] $AdminPassword,
    [ValidateSet('1', '2')]
    [string] $DatabaseChoice = '2',
    [string] $DbHost,
    [int] $DbPort = 1433,
    [string] $DbName,
    [string] $DbUsername,
    [string] $DbPassword,
    [switch] $SkipSslPrompt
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

    $mode = $Mode
    if ([string]::IsNullOrWhiteSpace($mode)) {
        while ($mode -notin @('1', '2', '3', '4', '5', '6', '7')) {
            Write-Host ''
            Write-Host 'Choose an action:'
            Write-Host '  1. Fresh installation'
            Write-Host '  2. Reinstallation (keep existing .env and database)'
            Write-Host '  3. Uninstall Laravel, queue, scheduler, Reverb, and HTTPS services (keep application and database)'
            Write-Host '  4. Configure/update SSL certificate'
            Write-Host '  5. Exit'
            Write-Host '  6. Stop all Laravel, queue, scheduler, Reverb, and HTTPS services'
            Write-Host '  7. Start all Laravel, queue, scheduler, Reverb, and HTTPS services'
            $mode = Read-Host 'Enter 1, 2, 3, 4, 5, 6, or 7'
        }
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

    if ($mode -eq '3') {
        if ([string]::IsNullOrWhiteSpace($Mode)) {
            $confirmation = Read-Host 'Remove the Laravel, queue, scheduler, Reverb, and HTTPS services and their firewall rules? Application files and database will be kept. [y/N]'
            if ($confirmation -notmatch '^(y|yes)$') {
                Write-Host 'Uninstall cancelled.'
                exit 21
            }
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
        if ($ServerPort -gt 0) {
            $listener = $null
            try {
                $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Any, $ServerPort)
                $listener.Start()
            } catch [System.Net.Sockets.SocketException] {
                throw "Port $ServerPort is already in use. Choose another application port."
            } finally {
                if ($null -ne $listener) {
                    $listener.Stop()
                }
            }
            $serverPort = $ServerPort
        } else {
            $serverPort = Read-Port 'Application server port (must be free)'
        }
        $ipForUrl = $appUrlIp.ToString()

        $centralDomain = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-DomainValue 'CENTRAL_DOMAIN_LOCAL' 'admin.saas.test' } else { $CentralDomain }
        $tenantLocalDomain = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-DomainValue 'TENANT_BASE_DOMAIN_LOCAL' 'saas.test' } else { $TenantLocalDomain }
        $tenantProdDomain = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-DomainValue 'TENANT_BASE_DOMAIN_PROD' 'myapp.com' } else { $TenantProdDomain }

        $databaseChoice = ''
        if (-not [string]::IsNullOrWhiteSpace($Mode)) {
            $databaseChoice = $DatabaseChoice
        } else {
            while ($databaseChoice -notin @('1', '2')) {
                Write-Host ''
                Write-Host 'Choose central database:'
                Write-Host '  1. Microsoft SQL Server'
                Write-Host '  2. SQLite'
                $databaseChoice = Read-Host 'Enter 1 or 2'
            }
        }

        $values = [ordered]@{
            'APP_URL' = ConvertTo-DotEnvValue "http://${ipForUrl}:$serverPort"
            'CENTRAL_DOMAIN_LOCAL' = ConvertTo-DotEnvValue $centralDomain
            'TENANT_BASE_DOMAIN_LOCAL' = ConvertTo-DotEnvValue $tenantLocalDomain
            'TENANT_BASE_DOMAIN_PROD' = ConvertTo-DotEnvValue $tenantProdDomain
            'CENTRAL_ADMIN_NAME' = ConvertTo-DotEnvValue $(if ([string]::IsNullOrWhiteSpace($Mode)) { Read-RequiredValue 'Central administrator name' } else { $AdminName })
        }

        $adminEmail = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-RequiredValue 'Central administrator email' } else { $AdminEmail }
        try {
            [void][System.Net.Mail.MailAddress]::new($adminEmail)
        } catch {
            throw 'Enter a valid email address for the central administrator.'
        }
        $values['CENTRAL_ADMIN_EMAIL'] = ConvertTo-DotEnvValue $adminEmail
        $values['CENTRAL_ADMIN_PASSWORD'] = ConvertTo-DotEnvValue $(if ([string]::IsNullOrWhiteSpace($Mode)) { Read-ConfirmedPassword 'Central administrator password' } else { $AdminPassword })

        if ($databaseChoice -eq '1') {
            $hostName = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-RequiredValue 'DB_HOST' } else { $DbHost }
            $databasePort = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-DatabasePort } else { $DbPort }
            $databaseName = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-RequiredValue 'DB_DATABASE' } else { $DbName }
            if ($databaseName -notmatch '^[A-Za-z0-9_]{1,128}$') {
                throw 'DB_DATABASE must contain only letters, numbers, or underscores (up to 128 characters).'
            }
            $databaseUsername = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-RequiredValue 'DB_USERNAME' } else { $DbUsername }
            $databasePassword = if ([string]::IsNullOrWhiteSpace($Mode)) { Read-ConfirmedPassword 'DB_PASSWORD' } else { $DbPassword }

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
    } elseif ($mode -eq '1' -and -not $SkipSslPrompt) {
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
