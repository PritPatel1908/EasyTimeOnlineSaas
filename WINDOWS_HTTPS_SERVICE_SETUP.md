# Windows HTTPS deployment guide

Yeh guide EasyTimeOnlineSaas ko Windows par standalone HTTPS service ke roop
mein chalane ke liye hai. Is setup mein IIS use nahi hota: Caddy certificate
aur HTTPS binding handle karta hai, PHP FastCGI Laravel chalata hai, aur NSSM
background processes ko Windows services ke roop mein register karta hai.

## 1. Setup ka overview

Browser ko sirf ek public endpoint dikhai dega:

```text
https://<certificate-hostname>:4015
```

Server par processes is tarah chalenge:

| Component | Bind address | Kaam |
| --- | --- | --- |
| Caddy | Public TCP `4015` | TLS, Laravel requests, WebSocket proxy |
| PHP FastCGI | `127.0.0.1:9000` | Laravel PHP requests |
| Laravel Reverb | `127.0.0.1:8080` | Live notifications/WebSockets |
| Queue workers | Outbound/local process | Central aur tenant queued jobs |
| Laravel scheduler | Local process | Scheduled Laravel tasks |

Ports `9000` aur `8080` ko internet/Windows Firewall par expose nahi karna.
Windows service installer in chhe services ko register karta hai:
`EasyTimePhpFastCgi`, `EasyTimeCaddy`, `EasyTimeReverb`,
`EasyTimeQueueCentral`, `EasyTimeQueueTenant`, aur `EasyTimeScheduler`.

## 2. Server aur hostname pehle taiyar karein

1. Server par app ke liye ek stable folder rakhein, jaise
   `C:\Apps\EasyTimeOnlineSaas`. Folder ko kisi interactive user's temporary
   profile ya network share par na rakhein.
2. DNS mein app hostname ka `A`/`AAAA` record server ke public IP par point
   karein. Wildcard certificate ho to har tenant hostname bhi uske SAN/wildcard
   scope mein hona chahiye.
3. Network firewall, cloud security group aur Windows Firewall mein inbound
   TCP `4015` allow karne ki planning karein.
4. Confirm karein ki port `4015` kisi doosre process se occupied nahi hai:

   ```powershell
   Get-NetTCPConnection -LocalPort 4015 -ErrorAction SilentlyContinue
   ```

5. Production ke liye supported database, mail transport, tenant domain
   mapping, aur tenant databases pehle se plan/configure karein. Project `.env`
   example SQLite use karta hai; production/concurrent queue workloads ke liye
   MySQL ya PostgreSQL use karein.

## 3. SSL certificate aur private key ko secure karein

Project ke `ssl` folder mein certificate aur key ka pair hai:

```text
ssl\_wildcard.easytimeonlinenew.in+3.pem
ssl\_wildcard.easytimeonlinenew.in+3-key.pem
```

Installer in files ko default ke roop mein leta hai. Production ke liye
recommended tareeqa:

1. Certificate ka SAN/expiry verify karein; usmein browser wala hostname hona
   chahiye. Certificate file mein leaf certificate aur required intermediate
   chain honi chahiye.
2. Private key ko repository ke bahar protected directory mein rakhein, jaise
   `C:\TLS\EasyTimeOnline\private-key.pem`; certificate ko bhi wahan rakhna
   convenient hai.
3. Windows service account ko certificate read access aur private key par
   minimum required read access dein. Private key ko logs, screenshots, chat,
   ya source control mein copy na karein.
4. Is repository mein key pehle se Git-tracked hai. `.gitignore` rule existing
   tracked file ko untrack nahi karta. Agar repo kisi remote/shared location
   par gaya hai, key ko exposed maan kar certificate reissue/rotate karein aur
   purani key ko repository history se remove karne ka security process follow
   karein. Nayi key ke liye installer ke external TLS path options use karein.

Caddy service start hote waqt certificate/key pair ko load karega. Galat,
expired, unreadable, ya mismatched pair par Caddy start nahi hoga.

## 4. PHP 8.3 CLI aur FastCGI install karein

PHP ke [official Windows downloads](https://windows.php.net/download/) se
compatible x64 build ka CLI aur CGI executable install karein.
PHP distribution mein `php.exe` aur `php-cgi.exe` dono hone chahiye. Install
directory ka example:

```text
C:\Program Files\PHP\php83\
```

PowerShell mein verify karein:

```powershell
& "C:\Program Files\PHP\v8.3\php.exe" -v
& "C:\Program Files\PHP\v8.3\php-cgi.exe" -v
& "C:\Program Files\PHP\v8.3\php.exe" -m
```

`php.ini` mein project/composer ki required extensions enabled hon. Database
ke mutabiq `pdo_mysql` ya `pdo_pgsql`, aur app ke liye required `openssl`,
`curl`, `mbstring`, `fileinfo`, `xml`, `zip`, `gd`, `intl` etc. verify karein.
Extensions PHP CLI aur PHP-CGI dono ko milni chahiye. Project directory se platform requirements check karein:

```powershell
composer check-platform-reqs
```

Agar `composer` command nahi milta, Composer install karein. PHP extension errors ko ignore
karne ke bajaye `php.ini` mein theek karein.

Composer aur Node.js/npm bhi install karein, kyunki production dependencies aur
Vite assets server par build honge. Official downloads: [Composer](https://getcomposer.org/download/)
aur [Node.js](https://nodejs.org/en/download/). Verify:

```powershell
composer --version
node --version
npm --version
```

## 5. Caddy aur NSSM install karein

1. [Official Caddy install guide](https://caddyserver.com/docs/install) se
   Caddy v2 ka Windows executable lein. Example:

   ```text
   C:\Tools\Caddy\caddy.exe
   ```

2. [Official NSSM download page](https://nssm.cc/download) se NSSM ka Windows
   executable lein. Example:

   ```text
   C:\Tools\nssm\win64\nssm.exe
   ```

3. Dono binary paths ko verify karein:

   ```powershell
   & "C:\Tools\Caddy\caddy.exe" version
   & "C:\Tools\nssm\win64\nssm.exe" version
   ```

Installer ko dono executable ke absolute paths diye jayenge, isliye PATH
modify karna zaroori nahi hai.

## 6. Project files aur environment configure karein

1. Project ko server ke permanent folder mein deploy/copy karein, jaise:

   ```text
   C:\Apps\EasyTimeOnlineSaas
   ```

2. Initial interactive setup ke liye project ke `Scripts\manage_services.bat`
   ko run karein aur administrator approval dein. Wizard fresh installation ya
   reinstallation poochta hai; fresh setup mein app IP/port, domains, central
   administrator aur SQLite/SQL Server values leta hai. Port unavailable ho to
   doosra port maangta hai, SQL Server database ko maujooda data delete kiye
   bina create/check karta hai, phir central migrations aur seed chalata hai.
   Reinstallation existing `.env` ko badle bina migrations aur seed chalata
   hai. Wizard `.env` configure karta hai; Caddy/PHP/Windows services alag se
   configure karne hote hain. Wizard `APP_URL` ko `http://IP:port` set karta
   hai; production HTTPS hostname/certificate taiyar hone ke baad `APP_URL` ko
   us public HTTPS URL par update karein.

3. Project root mein `.env` file ensure karein. Production mein in values ko
   apne real hostname aur database ke saath set karein. Neeche ke example
   database names/user/password aur hostnames ko apne actual values se replace
   karein:

   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://app.example.com:4015
   SESSION_SECURE_COOKIE=true

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=easytimeonline
   DB_USERNAME=easytime_app
   DB_PASSWORD=replace-with-a-unique-secret

   REVERB_SERVER_HOST=127.0.0.1
   REVERB_SERVER_PORT=8080
   REVERB_HOST=127.0.0.1
   REVERB_PORT=8080
   REVERB_SCHEME=http
   REVERB_ALLOWED_ORIGINS=app.example.com,tenant.example.com
   VITE_REVERB_HOST=app.example.com
   VITE_REVERB_PORT=4015
   VITE_REVERB_SCHEME=https
   ```

   `DB_CONNECTION` central connection ko select karta hai. Tenant database
   connections, tenant database provisioning, aur production domains ko app ke
   existing tenancy setup ke mutabiq configure karein. `REVERB_ALLOWED_ORIGINS`
   mein scheme ya port nahi, sirf allowed hostnames comma-separated dein.

4. Existing installation ka `APP_KEY`, Reverb app ID/key/secret, database
   credentials aur mail credentials preserve karein. Unhein example values se
   replace na karein. Nayi installation mein hi, jab `.env` mein `APP_KEY`
   blank ho, key generate karein:

   ```powershell
   php artisan key:generate
   ```

5. `.env` ko source control mein commit na karein. Database password, app key,
   Reverb secret, aur mail credentials ko restricted rakhein.

## 7. Composer, frontend aur database prepare karein

Project root se commands chalayein:

```powershell
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan optimize:clear
php artisan migrate --force
```

`php artisan migrate --force` central database migrations chalata hai.
Production tenant databases pehle create/provision hon aur unki migration
policy confirm ho; uske baad tenant migrations chalayein:

```powershell
php artisan tenants:migrate --force
```

Tenant migration command ko tabhi chalayein jab intended tenants aur unke
database connections sahi configure hon. Agar app ke paas pehle se populated
database hai, migration se pehle backup lein aur deployment runbook follow
karein.

Frontend assets ko `npm run build` se generate karna zaroori hai, khaaskar
`VITE_REVERB_*` values badalne ke baad. Vite values build ke waqt assets mein
embed hoti hain; sirf `.env` edit karne se deployed JavaScript update nahi
hota.

## 8. Caddy HTTPS config ko validate karein

`windows\Caddyfile` port `4015` bind karta hai, Laravel ke `public` folder ko
serve karta hai, `/app/*` WebSocket requests ko Reverb par proxy karta hai, aur
PHP requests ko FastCGI par bhejta hai.

Installer Caddy ke liye `APP_ROOT`, `TLS_CERT_FILE`, aur `TLS_KEY_FILE`
environment variables set karta hai. Is workspace ka project root
`E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas` hai. PowerShell mein
project root par jaakar isi config ko validate karein:

```powershell
Set-Location 'E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas'
$env:APP_ROOT = (Get-Location).Path.Replace('\', '/')
$env:TLS_CERT_FILE = (Resolve-Path '.\ssl\_wildcard.easytimeonlinenew.in+3.pem').Path.Replace('\', '/')
$env:TLS_KEY_FILE = (Resolve-Path '.\ssl\_wildcard.easytimeonlinenew.in+3-key.pem').Path.Replace('\', '/')
& 'C:\Tools\Caddy\caddy.exe' validate --config .\windows\Caddyfile --adapter caddyfile
```

Yeh commands project ke maujooda `ssl` certificate/key files ko use karti
hain. Production mein Step 3 ke mutabiq private key ko repository se bahar
protected folder mein rakhein, aur `TLS_CERT_FILE`/`TLS_KEY_FILE` ko unke
absolute paths se set karein. Agar Caddy kisi aur location par install hai,
`C:\Tools\Caddy\caddy.exe` ko uske actual path se replace karein.
Validation error aaye to service install karne se pehle usse fix karein.

## 9. Windows services install aur start karein

1. Elevated PowerShell kholein: Start menu mein PowerShell par right-click
   karke **Run as administrator** chunein.
2. Project root par jaayein:

   ```powershell
   Set-Location 'E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas'
   ```

3. Installer ko actual binary paths aur secure TLS paths ke saath run karein:

   ```powershell
   .\windows\install-services.ps1 `
     -PhpPath 'C:\Program Files\PHP\v8.3\php.exe' `
     -PhpCgiPath 'C:\Program Files\PHP\v8.3\php-cgi.exe' `
     -CaddyPath 'C:\Tools\Caddy\caddy.exe' `
     -NssmPath 'C:\Tools\nssm\win64\nssm.exe' `
     -TlsCertificatePath 'E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas\ssl\certificate.pem' `
     -TlsPrivateKeyPath 'E:\Indian Infotech Work\Softwares\EasyTimeOnlineSaas\ssl\private-key.pem' `
     -SkipExistingServices
   ```

4. `-SkipExistingServices` ke saath installer existing services ko bina
   reconfigure/restart kiye chhodta hai, aur sirf missing services install aur
   start karta hai. Agar `EasyTimeCaddy` pehle se installed hai, uski current
   certificate/configuration settings waise hi rahengi. Existing services
   skip nahi karne hon to switch hata dein; installer phir existing service
   par ruk jayega. Partial failure par `Get-Service EasyTime*` se check karein
   aur logs dekh kar cause resolve karein.

   NSSM 2.24 ke saath modern Windows par services start na hon (jaise
   Event 1050/1051 ya processes turant exit hon), to elevated PowerShell mein
   pehle sabhi existing services stop karke `AppNoConsole` workaround set
   karein:

   ```powershell
   $nssm = 'C:\Tools\nssm\win64\nssm.exe'
   $services = @(
     'EasyTimePhpFastCgi',
     'EasyTimeCaddy',
     'EasyTimeReverb',
     'EasyTimeQueueCentral',
     'EasyTimeQueueTenant',
     'EasyTimeScheduler'
   )
   Get-Service -Name $services |
     Where-Object { $_.Status -ne 'Stopped' } |
     Stop-Service -Force
   foreach ($service in $services) {
     & $nssm set $service AppNoConsole 1
     if ($LASTEXITCODE -ne 0) { throw "Could not set AppNoConsole for $service" }
   }
   Start-Service -Name $services
   Get-Service -Name $services
   ```

   Agar services phir bhi `Paused` hon, installed NSSM `2.24` (2014) ko
   official NSSM `2.24-101` ya newer build se replace karein. Elevated
   PowerShell mein pehle services stop karke official x64 build download aur
   existing NSSM executable ka backup banayein:

   ```powershell
   $nssmPath = 'C:\Tools\nssm\win64\nssm.exe'
   $services = @(
     'EasyTimePhpFastCgi',
     'EasyTimeCaddy',
     'EasyTimeReverb',
     'EasyTimeQueueCentral',
     'EasyTimeQueueTenant',
     'EasyTimeScheduler'
   )
   Get-Service -Name $services |
     Where-Object { $_.Status -ne 'Stopped' } |
     Stop-Service -Force

   $zip = Join-Path $env:TEMP 'nssm-2.24-101-g897c7ad.zip'
   $extract = Join-Path $env:TEMP 'nssm-2.24-101-g897c7ad'
   Invoke-WebRequest `
     -Uri 'https://nssm.cc/ci/nssm-2.24-101-g897c7ad.zip' `
     -OutFile $zip
   Expand-Archive -LiteralPath $zip -DestinationPath $extract -Force
   $newNssm = Get-ChildItem -LiteralPath $extract -Filter nssm.exe -Recurse |
     Where-Object { $_.FullName -match '\\win64\\nssm.exe$' } |
     Select-Object -First 1 -ExpandProperty FullName
   if (-not $newNssm) { throw 'The downloaded x64 NSSM executable was not found.' }

   $backup = "$nssmPath.backup-2.24"
   if (-not (Test-Path -LiteralPath $backup)) {
     Copy-Item -LiteralPath $nssmPath -Destination $backup
   }
   Copy-Item -LiteralPath $newNssm -Destination $nssmPath -Force
   (Get-Item -LiteralPath $nssmPath).VersionInfo |
     Select-Object FileVersion,ProductVersion
   ```

   Version verify karne ke baad services start karke status check karein:

   ```powershell
   Start-Service -Name $services
   Get-Service -Name $services
   ```

5. Services default Windows service identity ke under install hoti hain.
   Production mein `services.msc` ke **Log On** tab se dedicated least-
   privilege service account configure karna preferable hai. Account ko:
   - app files aur `.env` read karne ka access,
   - TLS certificate aur private key read access,
   - `storage` aur `bootstrap\cache` par required write/modify access,
   - PHP, Caddy, NSSM aur database/network resources ke liye required access
   dein.

## 10. Firewall aur DNS ke baad HTTPS verify karein

Inbound Windows Firewall rule elevated PowerShell se add karein:

```powershell
New-NetFirewallRule `
  -DisplayName 'EasyTime HTTPS 4015' `
  -Direction Inbound `
  -Protocol TCP `
  -LocalPort 4015 `
  -Action Allow
```

Network firewall/cloud security group par bhi TCP `4015` allow karein. PHP
FastCGI `9000` aur Reverb `8080` ke liye inbound rule na banayein.

Service status aur listener check karein:

```powershell
Get-Service EasyTimePhpFastCgi,EasyTimeCaddy,EasyTimeReverb,EasyTimeQueueCentral,EasyTimeQueueTenant,EasyTimeScheduler
Get-NetTCPConnection -LocalPort 4015 -State Listen
```

Phir server aur ek doosre client machine se test karein:

```powershell
Test-NetConnection app.example.com -Port 4015
Invoke-WebRequest 'https://app.example.com:4015/up'
```

`app.example.com` ko apne certificate ke actual hostname se replace karein.
Browser mein `https://app.example.com:4015` khol kar certificate
hostname/expiry, login, static assets aur tenant hostnames verify karein.
Live updates use hote hon to browser Developer Tools mein WebSocket connection
`wss://app.example.com:4015/app/...` establish hona chahiye.

## 11. Service control, logs aur routine operations

Status:

```powershell
Get-Service EasyTime*
```

Restart, for example after `.env`/code update:

```powershell
Restart-Service EasyTimeCaddy
Restart-Service EasyTimeReverb
Restart-Service EasyTimeQueueCentral
Restart-Service EasyTimeQueueTenant
Restart-Service EasyTimeScheduler
```

PHP FastCGI configuration ya PHP binary badli ho to `EasyTimePhpFastCgi` bhi
restart karein. Service logs yahan likhe jaate hain:

```text
storage\logs\EasyTime*.out.log
storage\logs\EasyTime*.err.log
```

Laravel application logs `storage\logs` mein hi rahenge. Passwords, private
keys ya full `.env` ko logs mein paste/share na karein.

## 12. Code update/deployment ka safe sequence

1. Backup lein, aur database migration plan review karein.
2. Queue, scheduler, Reverb aur web services ko update ke dauran stop karein:

   ```powershell
   Stop-Service EasyTimeScheduler,EasyTimeQueueTenant,EasyTimeQueueCentral,EasyTimeReverb,EasyTimeCaddy
   ```

3. Code update karein; phir dependencies/assets update:

   ```powershell
   composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
   npm ci
   npm run build
   php artisan optimize:clear
   php artisan migrate --force
   php artisan tenants:migrate --force
   ```

4. Services ko start karein aur Step 10 ke checks dobara chalayein. Queue worker
   services restart karna zaroori hai, taaki old code memory mein na rahe.

Production deployment mein migrations ko app-specific backup/maintenance
process ke saath coordinate karein. Har deployment par `APP_KEY` ya Reverb
secrets regenerate na karein.

## 13. Common problems

| Symptom | Kya check karein |
| --- | --- |
| Service install command missing | Elevated PowerShell use karein; Caddy/NSSM paths sahi dein. |
| Installer kahe service already exists | Agar existing service ko preserve karke baaki install karne hain, `-SkipExistingServices` use karein; warna `Get-Service EasyTime*` aur NSSM registrations inspect karke pehle existing service ko repair/remove karein. |
| `EasyTimeCaddy` start nahi hota | Caddy validate command chalayein; cert/key paths, read ACL, expiry, SAN, port `4015`, aur Caddy error log check karein. |
| Browser certificate warning | URL ka hostname certificate SAN se match kare, chain complete ho, aur correct certificate deploy hua ho. |
| HTTP 502/blank response | `EasyTimePhpFastCgi` status/logs, `php-cgi.exe`, PHP extensions aur loopback `9000` check karein. |
| Laravel error page | `.env`, database connectivity, PHP extensions, Laravel logs, `APP_DEBUG=false`, aur storage/cache write permissions check karein. |
| Static assets missing | `npm run build` dobara chalayein aur `public\build` present verify karein. |
| Login/cookie secure issue | `APP_URL`, HTTPS scheme, `SESSION_SECURE_COOKIE=true`, aur session/domain config check karein. |
| WebSockets connect nahi hote | `REVERB_SERVER_HOST=127.0.0.1`, server port `8080`, public `VITE_REVERB_*`, allowed origins, aur latest `npm run build` verify karein. |
| Remote machine se site nahi khulti | DNS, server listener `4015`, Windows Firewall, upstream/cloud firewall, aur port forwarding check karein. |

## 14. Services remove karna

Service registrations hatane se pehle backup lein. Elevated PowerShell mein
services stop karke NSSM se sirf listed service registrations remove karein;
yeh project files ya database delete nahi karta:

```powershell
$nssm = 'C:\Tools\nssm\win64\nssm.exe'
& $nssm stop EasyTimeScheduler
& $nssm stop EasyTimeQueueTenant
& $nssm stop EasyTimeQueueCentral
& $nssm stop EasyTimeReverb
& $nssm stop EasyTimeCaddy
& $nssm stop EasyTimePhpFastCgi

& $nssm remove EasyTimeScheduler confirm
& $nssm remove EasyTimeQueueTenant confirm
& $nssm remove EasyTimeQueueCentral confirm
& $nssm remove EasyTimeReverb confirm
& $nssm remove EasyTimeCaddy confirm
& $nssm remove EasyTimePhpFastCgi confirm
```

Windows Firewall rule ko alag se remove karna ho:

```powershell
Remove-NetFirewallRule -DisplayName 'EasyTime HTTPS 4015'
```

