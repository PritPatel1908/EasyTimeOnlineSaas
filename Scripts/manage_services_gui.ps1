param(
    [string] $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing

$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = [Security.Principal.WindowsPrincipal]::new($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    [System.Windows.Forms.MessageBox]::Show(
        'Please run Scripts\manage_services.bat as administrator.',
        'Administrator access required',
        'OK',
        'Warning'
    )
    exit 21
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

$form = [System.Windows.Forms.Form]::new()
$form.Text = 'EasyTime Service Manager'
$form.Size = [System.Drawing.Size]::new(980, 680)
$form.StartPosition = 'CenterScreen'
$form.MinimumSize = [System.Drawing.Size]::new(820, 560)
$form.BackColor = [System.Drawing.Color]::FromArgb(245, 247, 250)
$form.Font = [System.Drawing.Font]::new('Segoe UI', 9)

$header = [System.Windows.Forms.Panel]::new()
$header.Dock = 'Top'
$header.Height = 78
$header.BackColor = [System.Drawing.Color]::FromArgb(38, 47, 66)
$form.Controls.Add($header)

$title = [System.Windows.Forms.Label]::new()
$title.Text = 'EasyTime Service Manager'
$title.ForeColor = [System.Drawing.Color]::White
$title.Font = [System.Drawing.Font]::new('Segoe UI Semibold', 18)
$title.Location = [System.Drawing.Point]::new(24, 14)
$title.AutoSize = $true
$header.Controls.Add($title)

$subtitle = [System.Windows.Forms.Label]::new()
$subtitle.Text = $ProjectRoot
$subtitle.ForeColor = [System.Drawing.Color]::FromArgb(190, 199, 216)
$subtitle.Location = [System.Drawing.Point]::new(26, 48)
$subtitle.AutoSize = $true
$header.Controls.Add($subtitle)

$tabs = [System.Windows.Forms.TabControl]::new()
$tabs.Dock = 'Fill'
$form.Controls.Add($tabs)
$tabs.BringToFront()

$statusPage = [System.Windows.Forms.TabPage]::new('Services')
$setupPage = [System.Windows.Forms.TabPage]::new('Setup')
$sslPage = [System.Windows.Forms.TabPage]::new('HTTPS')
$logsPage = [System.Windows.Forms.TabPage]::new('Activity')
$tabs.TabPages.AddRange(@($statusPage, $setupPage, $sslPage, $logsPage))

$statusGrid = [System.Windows.Forms.DataGridView]::new()
$statusGrid.Dock = 'Top'
$statusGrid.Height = 260
$statusGrid.ReadOnly = $true
$statusGrid.AllowUserToAddRows = $false
$statusGrid.AllowUserToDeleteRows = $false
$statusGrid.RowHeadersVisible = $false
$statusGrid.SelectionMode = 'FullRowSelect'
$statusGrid.MultiSelect = $false
$statusGrid.BackgroundColor = [System.Drawing.Color]::White
$statusGrid.BorderStyle = 'None'
$statusGrid.AutoSizeColumnsMode = 'Fill'
$statusGrid.Columns.Add('Service', 'Service')
$statusGrid.Columns.Add('Status', 'Status')
$statusGrid.Columns.Add('Startup', 'Startup')
$statusGrid.Columns[0].FillWeight = 46
$statusGrid.Columns[1].FillWeight = 27
$statusGrid.Columns[2].FillWeight = 27
$statusPage.Controls.Add($statusGrid)

$buttonPanel = [System.Windows.Forms.Panel]::new()
$buttonPanel.Dock = 'Fill'
$buttonPanel.Padding = [System.Windows.Forms.Padding]::new(18, 16, 18, 18)
$statusPage.Controls.Add($buttonPanel)

function New-Button {
    param(
        [string] $Text,
        [int] $X,
        [int] $Y,
        [int] $Width,
        [System.Drawing.Color] $BackColor
    )

    $button = [System.Windows.Forms.Button]::new()
    $button.Text = $Text
    $button.Location = [System.Drawing.Point]::new($X, $Y)
    $button.Size = [System.Drawing.Size]::new($Width, 42)
    $button.FlatStyle = 'Flat'
    $button.FlatAppearance.BorderSize = 0
    $button.BackColor = $BackColor
    $button.ForeColor = [System.Drawing.Color]::White
    $button.Cursor = 'Hand'
    return $button
}

$startButton = New-Button 'Start All' 0 0 150 ([System.Drawing.Color]::FromArgb(46, 125, 90))
$stopButton = New-Button 'Stop All' 162 0 150 ([System.Drawing.Color]::FromArgb(190, 74, 74))
$restartButton = New-Button 'Restart All' 324 0 150 ([System.Drawing.Color]::FromArgb(75, 112, 170))
$refreshButton = New-Button 'Refresh' 486 0 150 ([System.Drawing.Color]::FromArgb(112, 124, 145))
$openButton = New-Button 'Open Application' 648 0 170 ([System.Drawing.Color]::FromArgb(90, 93, 180))
$buttonPanel.Controls.AddRange(@($startButton, $stopButton, $restartButton, $refreshButton, $openButton))

$activity = [System.Windows.Forms.RichTextBox]::new()
$activity.Multiline = $true
$activity.ReadOnly = $true
$activity.Dock = 'Fill'
$activity.BackColor = [System.Drawing.Color]::FromArgb(25, 29, 38)
$activity.ForeColor = [System.Drawing.Color]::FromArgb(210, 216, 226)
$activity.Font = [System.Drawing.Font]::new('Consolas', 9)
$activity.BorderStyle = 'None'
$logsPage.Controls.Add($activity)

function Write-Activity {
    param([string] $Message)

    $line = "[{0}] {1}" -f (Get-Date -Format 'HH:mm:ss'), $Message
    if ($activity.IsHandleCreated) {
        $activity.BeginInvoke([Action] {
            $activity.AppendText("$line`r`n")
            $activity.ScrollToCaret()
        })
    } else {
        $activity.AppendText("$line`r`n")
    }
}

function Quote-Argument {
    param([string] $Value)

    return '"' + $Value.Replace('"', '\"') + '"'
}

function Refresh-Status {
    $statusGrid.Rows.Clear()
    foreach ($serviceName in $managedServiceNames) {
        $service = Get-Service -Name $serviceName -ErrorAction SilentlyContinue
        if ($null -eq $service) {
            [void]$statusGrid.Rows.Add($serviceName, 'Not installed', '-')
        } else {
            [void]$statusGrid.Rows.Add($serviceName, $service.Status.ToString(), $service.StartType.ToString())
        }
    }
}

function Invoke-PowerShellAction {
    param(
        [string] $Title,
        [string] $ScriptPath,
        [string[]] $Arguments
    )

    Write-Activity "$Title started."
    $argumentsText = '-NoProfile -ExecutionPolicy Bypass -File ' + (Quote-Argument $ScriptPath)
    foreach ($argument in $Arguments) {
        $argumentsText += ' ' + $argument
    }

    $startInfo = [System.Diagnostics.ProcessStartInfo]::new()
    $startInfo.FileName = Join-Path $PSHOME 'powershell.exe'
    $startInfo.Arguments = $argumentsText
    $startInfo.UseShellExecute = $false
    $startInfo.CreateNoWindow = $true
    $startInfo.RedirectStandardOutput = $true
    $startInfo.RedirectStandardError = $true

    $process = [System.Diagnostics.Process]::new()
    $process.StartInfo = $startInfo
    $process.EnableRaisingEvents = $true
    $process.add_OutputDataReceived({
        param($sender, $eventArgs)
        if (-not [string]::IsNullOrEmpty($eventArgs.Data)) {
            Write-Activity $eventArgs.Data
        }
    })
    $process.add_ErrorDataReceived({
        param($sender, $eventArgs)
        if (-not [string]::IsNullOrEmpty($eventArgs.Data)) {
            Write-Activity $eventArgs.Data
        }
    })
    $process.add_Exited({
        param($sender, $eventArgs)
        $exitCode = $sender.ExitCode
        Write-Activity "$Title finished with exit code $exitCode."
        if ($statusGrid.IsHandleCreated) {
            $statusGrid.BeginInvoke([Action] { Refresh-Status })
        }
    })

    try {
        [void]$process.Start()
        $process.BeginOutputReadLine()
        $process.BeginErrorReadLine()
    } catch {
        [System.Windows.Forms.MessageBox]::Show($_.Exception.Message, 'Action failed', 'OK', 'Error')
    }
}

$setupPanel = [System.Windows.Forms.Panel]::new()
$setupPanel.Dock = 'Fill'
$setupPanel.AutoScroll = $true
$setupPage.Controls.Add($setupPanel)

function Add-SetupLabel {
    param([int] $Y, [string] $Text)
    $label = [System.Windows.Forms.Label]::new()
    $label.Text = $Text
    $label.Location = [System.Drawing.Point]::new(24, $Y)
    $label.Size = [System.Drawing.Size]::new(240, 20)
    $setupPanel.Controls.Add($label)
    return $label
}

function Add-SetupField {
    param([int] $X, [int] $Y, [int] $Width)
    $field = [System.Windows.Forms.TextBox]::new()
    $field.Location = [System.Drawing.Point]::new($X, $Y - 3)
    $field.Size = [System.Drawing.Size]::new($Width, 24)
    $setupPanel.Controls.Add($field)
    return $field
}

$section1 = [System.Windows.Forms.Label]::new()
$section1.Text = 'Application'
$section1.Location = [System.Drawing.Point]::new(24, 18)
$section1.Size = [System.Drawing.Size]::new(400, 26)
$section1.Font = [System.Drawing.Font]::new('Segoe UI Semibold', 12)
$setupPanel.Controls.Add($section1)

[void](Add-SetupLabel 58 'Application port')
$serverPortField = Add-SetupField 265 58 150
$serverPortField.Text = '4015'

[void](Add-SetupLabel 94 'Central local domain')
$centralDomainField = Add-SetupField 265 94 300
$centralDomainField.Text = 'admin.saas.test'

[void](Add-SetupLabel 130 'Tenant local domain')
$tenantLocalField = Add-SetupField 265 130 300
$tenantLocalField.Text = 'saas.test'

[void](Add-SetupLabel 166 'Tenant production domain')
$tenantProdField = Add-SetupField 265 166 300
$tenantProdField.Text = 'myapp.com'

$section2 = [System.Windows.Forms.Label]::new()
$section2.Text = 'Central administrator'
$section2.Location = [System.Drawing.Point]::new(24, 202)
$section2.Size = [System.Drawing.Size]::new(400, 26)
$section2.Font = [System.Drawing.Font]::new('Segoe UI Semibold', 12)
$setupPanel.Controls.Add($section2)

[void](Add-SetupLabel 242 'Name')
$adminNameField = Add-SetupField 265 242 300

[void](Add-SetupLabel 278 'Email')
$adminEmailField = Add-SetupField 265 278 300

[void](Add-SetupLabel 314 'Password')
$adminPasswordField = Add-SetupField 265 314 300
$adminPasswordField.UseSystemPasswordChar = $true

$section3 = [System.Windows.Forms.Label]::new()
$section3.Text = 'Central database'
$section3.Location = [System.Drawing.Point]::new(24, 350)
$section3.Size = [System.Drawing.Size]::new(400, 26)
$section3.Font = [System.Drawing.Font]::new('Segoe UI Semibold', 12)
$setupPanel.Controls.Add($section3)

[void](Add-SetupLabel 390 'Database type')
$databaseCombo = [System.Windows.Forms.ComboBox]::new()
$databaseCombo.Location = [System.Drawing.Point]::new(265, 387)
$databaseCombo.Size = [System.Drawing.Size]::new(300, 24)
$databaseCombo.DropDownStyle = 'DropDownList'
[void]$databaseCombo.Items.Add('SQLite')
[void]$databaseCombo.Items.Add('Microsoft SQL Server')
$databaseCombo.SelectedIndex = 0
$setupPanel.Controls.Add($databaseCombo)

$sqlFields = [System.Windows.Forms.Panel]::new()
$sqlFields.Location = [System.Drawing.Point]::new(24, 424)
$sqlFields.Size = [System.Drawing.Size]::new(560, 160)
$sqlFields.Visible = $false
$setupPanel.Controls.Add($sqlFields)

function Add-SqlField {
    param([int] $Y, [string] $LabelText, [bool] $Password = $false)

    $label = [System.Windows.Forms.Label]::new()
    $label.Text = $LabelText
    $label.Location = [System.Drawing.Point]::new(0, $Y)
    $label.Size = [System.Drawing.Size]::new(220, 20)
    $sqlFields.Controls.Add($label)

    $field = [System.Windows.Forms.TextBox]::new()
    $field.Location = [System.Drawing.Point]::new(241, $Y - 3)
    $field.Size = [System.Drawing.Size]::new(300, 24)
    $field.UseSystemPasswordChar = $Password
    $sqlFields.Controls.Add($field)
    return $field
}

$dbHostField = Add-SqlField 2 'SQL host'
$dbPortField = Add-SqlField 38 'SQL port'
$dbPortField.Text = '1433'
$dbNameField = Add-SqlField 74 'Database name'
$dbUserField = Add-SqlField 110 'SQL username'
$dbPasswordField = Add-SqlField 146 'SQL password' $true

$databaseCombo.add_SelectedIndexChanged({
    $sqlFields.Visible = ($databaseCombo.SelectedIndex -eq 1)
})

$freshButton = New-Button 'Run Fresh Installation' 24 590 220 ([System.Drawing.Color]::FromArgb(46, 125, 90))
$reinstallButton = New-Button 'Reinstall / Update Services' 256 590 220 ([System.Drawing.Color]::FromArgb(75, 112, 170))
$uninstallButton = New-Button 'Uninstall Services' 488 590 220 ([System.Drawing.Color]::FromArgb(190, 74, 74))
$setupPanel.Controls.AddRange(@($freshButton, $reinstallButton, $uninstallButton))

$freshButton.Add_Click({
    $port = 0
    if (-not [int]::TryParse($serverPortField.Text.Trim(), [ref]$port) -or $port -lt 1 -or $port -gt 65535) {
        [System.Windows.Forms.MessageBox]::Show('Enter a valid application port.', 'Validation', 'OK', 'Warning')
        return
    }
    if ([string]::IsNullOrWhiteSpace($adminNameField.Text) -or
        [string]::IsNullOrWhiteSpace($adminEmailField.Text) -or
        [string]::IsNullOrWhiteSpace($adminPasswordField.Text)) {
        [System.Windows.Forms.MessageBox]::Show('Name, email, and password are required.', 'Validation', 'OK', 'Warning')
        return
    }

    $dbChoice = '2'
    $extraArguments = @()
    if ($databaseCombo.SelectedIndex -eq 1) {
        $dbChoice = '1'
        $sqlPort = 0
        if (-not [int]::TryParse($dbPortField.Text.Trim(), [ref]$sqlPort) -or $sqlPort -lt 1 -or $sqlPort -gt 65535) {
            [System.Windows.Forms.MessageBox]::Show('Enter a valid SQL port.', 'Validation', 'OK', 'Warning')
            return
        }
        if ([string]::IsNullOrWhiteSpace($dbHostField.Text) -or
            [string]::IsNullOrWhiteSpace($dbNameField.Text) -or
            [string]::IsNullOrWhiteSpace($dbUserField.Text) -or
            [string]::IsNullOrWhiteSpace($dbPasswordField.Text)) {
            [System.Windows.Forms.MessageBox]::Show('Complete all SQL Server fields.', 'Validation', 'OK', 'Warning')
            return
        }
        $extraArguments = @(
            '-DbHost ' + (Quote-Argument $dbHostField.Text.Trim())
            '-DbPort ' + $sqlPort
            '-DbName ' + (Quote-Argument $dbNameField.Text.Trim())
            '-DbUsername ' + (Quote-Argument $dbUserField.Text.Trim())
            '-DbPassword ' + (Quote-Argument $dbPasswordField.Text)
        )
    }

    $arguments = @(
        '-ProjectRoot ' + (Quote-Argument $ProjectRoot)
        '-Mode 1'
        '-ServerPort ' + $port
        '-CentralDomain ' + (Quote-Argument $centralDomainField.Text.Trim())
        '-TenantLocalDomain ' + (Quote-Argument $tenantLocalField.Text.Trim())
        '-TenantProdDomain ' + (Quote-Argument $tenantProdField.Text.Trim())
        '-AdminName ' + (Quote-Argument $adminNameField.Text.Trim())
        '-AdminEmail ' + (Quote-Argument $adminEmailField.Text.Trim())
        '-AdminPassword ' + (Quote-Argument $adminPasswordField.Text)
        '-DatabaseChoice ' + $dbChoice
        '-SkipSslPrompt'
    ) + $extraArguments
    Invoke-PowerShellAction 'Fresh installation' (Join-Path $PSScriptRoot 'setup.ps1') $arguments
})

$reinstallButton.Add_Click({
    Invoke-PowerShellAction 'Reinstallation' (Join-Path $PSScriptRoot 'setup.ps1') @(
        '-ProjectRoot ' + (Quote-Argument $ProjectRoot)
        '-Mode 2'
    )
})

$uninstallButton.Add_Click({
    $answer = [System.Windows.Forms.MessageBox]::Show(
        'Remove all EasyTime Windows services and firewall rules? Application files and database will be kept.',
        'Confirm uninstall',
        'YesNo',
        'Warning'
    )
    if ($answer -eq 'Yes') {
        Invoke-PowerShellAction 'Service uninstall' (Join-Path $PSScriptRoot 'setup.ps1') @(
            '-ProjectRoot ' + (Quote-Argument $ProjectRoot)
            '-Mode 3'
        )
    }
})

$sslPanel = [System.Windows.Forms.Panel]::new()
$sslPanel.Dock = 'Fill'
$sslPage.Controls.Add($sslPanel)

$sslTitle = [System.Windows.Forms.Label]::new()
$sslTitle.Text = 'HTTPS certificate'
$sslTitle.Location = [System.Drawing.Point]::new(24, 18)
$sslTitle.Size = [System.Drawing.Size]::new(400, 26)
$sslTitle.Font = [System.Drawing.Font]::new('Segoe UI Semibold', 12)
$sslPanel.Controls.Add($sslTitle)

function Add-SslLabel {
    param([int] $Y, [string] $Text)
    $label = [System.Windows.Forms.Label]::new()
    $label.Text = $Text
    $label.Location = [System.Drawing.Point]::new(24, $Y)
    $label.Size = [System.Drawing.Size]::new(240, 20)
    $sslPanel.Controls.Add($label)
}

function Add-SslField {
    param([int] $Y, [int] $Width)
    $field = [System.Windows.Forms.TextBox]::new()
    $field.Location = [System.Drawing.Point]::new(265, $Y - 3)
    $field.Size = [System.Drawing.Size]::new($Width, 24)
    $sslPanel.Controls.Add($field)
    return $field
}

Add-SslLabel 58 'Certificate / full-chain PEM'
$certificateField = Add-SslField 58 390
$certificateBrowse = New-Button 'Browse...' 660 55 100 ([System.Drawing.Color]::FromArgb(112, 124, 145))
$sslPanel.Controls.Add($certificateBrowse)

Add-SslLabel 94 'Private key PEM'
$keyField = Add-SslField 94 390
$keyBrowse = New-Button 'Browse...' 660 91 100 ([System.Drawing.Color]::FromArgb(112, 124, 145))
$sslPanel.Controls.Add($keyBrowse)

Add-SslLabel 130 'HTTPS port'
$httpsPortField = Add-SslField 130 150
$httpsPortField.Text = '8443'

$certificateBrowse.Add_Click({
    $dialog = [System.Windows.Forms.OpenFileDialog]::new()
    $dialog.Filter = 'PEM certificate (*.pem;*.crt)|*.pem;*.crt|All files (*.*)|*.*'
    if ($dialog.ShowDialog() -eq 'OK') { $certificateField.Text = $dialog.FileName }
})
$keyBrowse.Add_Click({
    $dialog = [System.Windows.Forms.OpenFileDialog]::new()
    $dialog.Filter = 'PEM private key (*.key;*.pem)|*.key;*.pem|All files (*.*)|*.*'
    if ($dialog.ShowDialog() -eq 'OK') { $keyField.Text = $dialog.FileName }
})

$sslApplyButton = New-Button 'Apply HTTPS Configuration' 24 180 220 ([System.Drawing.Color]::FromArgb(46, 125, 90))
$sslRemoveButton = New-Button 'HTTPS removal via full uninstall' 256 180 220 ([System.Drawing.Color]::FromArgb(112, 124, 145))
$sslRemoveButton.Enabled = $false
$sslPanel.Controls.AddRange(@($sslApplyButton, $sslRemoveButton))

$sslApplyButton.Add_Click({
    $httpsPort = 0
    if (-not [int]::TryParse($httpsPortField.Text.Trim(), [ref]$httpsPort) -or $httpsPort -lt 1 -or $httpsPort -gt 65535 -or $httpsPort -in @(80, 443)) {
        [System.Windows.Forms.MessageBox]::Show('Use a valid HTTPS port other than 80 or 443.', 'Validation', 'OK', 'Warning')
        return
    }
    if ([string]::IsNullOrWhiteSpace($certificateField.Text) -or [string]::IsNullOrWhiteSpace($keyField.Text)) {
        [System.Windows.Forms.MessageBox]::Show('Select both certificate and private key files.', 'Validation', 'OK', 'Warning')
        return
    }
    Invoke-PowerShellAction 'HTTPS configuration' (Join-Path $ProjectRoot 'windows\configure-ssl.ps1') @(
        '-ProjectRoot ' + (Quote-Argument $ProjectRoot)
        '-CertificatePath ' + (Quote-Argument $certificateField.Text)
        '-PrivateKeyPath ' + (Quote-Argument $keyField.Text)
        '-HttpsPort ' + $httpsPort
        '-UseHttpsPortParameter'
    )
})

$startButton.Add_Click({
    Invoke-PowerShellAction 'Start all services' (Join-Path $ProjectRoot 'windows\start-services.ps1') @('-ProjectRoot ' + (Quote-Argument $ProjectRoot))
})
$stopButton.Add_Click({
    Invoke-PowerShellAction 'Stop all services' (Join-Path $ProjectRoot 'windows\stop-services.ps1') @('-ProjectRoot ' + (Quote-Argument $ProjectRoot))
})
$refreshButton.Add_Click({ Refresh-Status })
$restartButton.Add_Click({
    Invoke-PowerShellAction 'Stop all services for restart' (Join-Path $ProjectRoot 'windows\stop-services.ps1') @('-ProjectRoot ' + (Quote-Argument $ProjectRoot))
    [System.Threading.Tasks.Task]::Delay(3000).ContinueWith({
        if ($form.IsHandleCreated) {
            $form.BeginInvoke([Action] {
                Invoke-PowerShellAction 'Start all services after restart' (Join-Path $ProjectRoot 'windows\start-services.ps1') @('-ProjectRoot ' + (Quote-Argument $ProjectRoot))
            })
        }
    })
})
$openButton.Add_Click({
    $envPath = Join-Path $ProjectRoot '.env'
    if (-not (Test-Path -LiteralPath $envPath)) {
        [System.Windows.Forms.MessageBox]::Show('.env was not found.', 'Open application', 'OK', 'Warning')
        return
    }
    $entry = @(Get-Content -LiteralPath $envPath | Where-Object { $_ -match '^\s*APP_URL\s*=' })
    if ($entry.Count -ne 1) {
        [System.Windows.Forms.MessageBox]::Show('APP_URL could not be found in .env.', 'Open application', 'OK', 'Warning')
        return
    }
    if ($entry[0] -match '^\s*APP_URL\s*=\s*["'']?([^"''\s#]+)') {
        Start-Process $Matches[1]
    }
})

$form.Add_FormClosing({
    [System.Windows.Forms.Application]::Exit()
})

Refresh-Status
Write-Activity 'EasyTime Service Manager ready.'
[void]$form.ShowDialog()
