# Windows Laravel and queue services

This setup registers `EasyTimeLaravel`, which runs PHP's built-in server with
Laravel's router on all IPv4 interfaces, plus separate central and tenant queue
worker services. Optional HTTPS is provided by a separate Caddy service,
`EasyTimeCaddySSL`, reverse-proxying requests to Laravel. It does not install
FastCGI, Reverb, or the scheduler.

> PHP's built-in server is not a hardened production
> web server. Use it on a trusted network; do not expose it directly to the
> public internet for production workloads.

## 1. Configure the application

Run `Scripts\manage_services.bat` and approve the administrator prompt. The
wizard does not ask for a server IP. It detects an active IPv4 address for
`APP_URL` and asks for the application port. After setup succeeds, the batch
file installs and starts the Laravel service and both queue worker services.
The web service binds to `0.0.0.0`
on the selected port; clients must use the detected/reachable server IP, not
`0.0.0.0`. Rerunning the batch file updates an existing NSSM-managed
`EasyTimeLaravel` registration in place; it does not uninstall and recreate it.
Choose **Uninstall Laravel, queue, and HTTPS services** from the wizard to remove
the services and their matching firewall rules while keeping application files
and the database.
During a fresh installation, the wizard offers optional SSL certificate and
private-key file paths after the Laravel service starts. It supports a single
PEM certificate or a full-chain PEM bundle such as `fullchain.pem`. For a
certificate folder containing separate `.cer` chain files and `fullchain.pem`,
select the full-chain option and provide the matching private-key file; the
separate chain files are not needed when the full chain is included. Leave the
certificate selection blank to keep the HTTP-only setup. Choose
**Configure/update SSL certificate** later to install or replace those files
without rerunning the application setup; leave the selection blank there to
cancel without changing the current SSL configuration. Choose **Exit** to close
the wizard without making changes.
The SSL prompt lets you choose an HTTPS port (default `8443`); ports `80` and
`443` are rejected because they are used by another project. The selected port
is saved in the Caddyfile and reused during reinstallation.
The SSL certificate and key paths are saved in
`windows\Tools\Caddy\Caddyfile`. Reinstallation reuses those saved paths and
starts or updates the Caddy HTTPS service automatically. If paths were saved by
an earlier setup under `storage\ssl\Caddyfile`, reinstallation migrates them to
the bundled Caddyfile.

Ensure `.env` contains the HTTP `APP_URL` produced by the wizard, for example:

```env
APP_URL=http://192.168.1.52:4015
```

## 2. Service requirements

PHP CLI must be available on `PATH`. The installer first uses the repository's
`windows\Tools\nssm\win64\nssm.exe`, then checks `windows\Tools\nssm\win32`,
common system paths, and `PATH`. If it cannot find NSSM, it asks for the full
path to `nssm.exe`.

The installer reads the port from `.env`'s `APP_URL`, checks that the port is
free, installs or updates `EasyTimeLaravel`, and creates an inbound
Windows Firewall rule for that TCP port on all network profiles. The command
window stays open at the end so setup or service-install errors remain visible.
It allows up to 90 seconds for Laravel to open the listener. Automatic startup
and process-restart behavior are enabled only after the listener check passes,
so a failed installation will not leave a broken service restarting in a loop.
The service runs as the built-in `NetworkService` account instead of
`LocalSystem`.

The queue workers also run as `NetworkService`, using the project root as their
working directory. Central SaaS admin jobs use the `database` connection and
`default` queue. Tenant jobs use `database_tenant` and all tenant queues:

```text
php artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=3600
php artisan queue:work database_tenant --queue=tenant,notifications,import,export,activity-log,processing,low --sleep=3 --tries=3 --timeout=3600
```

These are installed as `EasyTimeCentralQueue` and `EasyTimeTenantQueue` and
configured to start automatically and restart if the worker exits. Rerun
`Scripts\manage_services.bat` and choose **Reinstallation** to update/restart
the web and queue services after changing the application or `.env`.

The service runs PHP's built-in server directly with Laravel's router script,
instead of having `artisan serve` spawn a second PHP process:

```text
php -S 0.0.0.0:<APP_URL port> ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
```

The installer uses the project's root `server.php` when present; otherwise it
uses Laravel's built-in router. It passes the router path relative to `public`
to avoid Windows command-line quoting issues when the project path contains
spaces. Output and errors are captured in the NSSM log files below. Restart the
relevant services after changing `.env`:

```powershell
Restart-Service EasyTimeLaravel, EasyTimeCentralQueue, EasyTimeTenantQueue
```

Check queue worker service status with:

```powershell
Get-Service EasyTimeCentralQueue, EasyTimeTenantQueue
```

## 3. Verify access

Check the service and listener:

```powershell
Get-Service EasyTimeLaravel
Get-NetTCPConnection -LocalPort 4015 -State Listen
Invoke-WebRequest 'http://127.0.0.1:4015/up'
```

Replace `4015` with the port in `.env`. From another device, open
`http://<server-ip>:<port>`; for example, `http://192.168.1.52:4015`.
Access from another network also requires routing and any upstream firewall
to allow the port. The PHP built-in server remains available over HTTP on its
configured port; it does not provide HTTPS. When SSL is configured, Caddy
serves HTTPS on the selected TCP port and proxies to the Laravel service. It
does not bind to ports 80 or 443, which remain available for other projects.
Open `https://<server-hostname>:<selected-port>` to reach this app over HTTPS;
for the default port, use `https://<server-hostname>:8443`. The certificate
must be valid for the hostname clients use, and its files must remain
accessible to the Windows NetworkService account. Laravel trusts forwarded
HTTPS headers only from Caddy on loopback, so generated secure URLs use HTTPS.
The installer opens the selected TCP port in Windows Firewall. The Laravel
HTTP port remains open as before.

The active Caddy configuration and HTTPS logs are stored in
`windows\Tools\Caddy\Caddyfile` and
`storage\logs\windows-service\EasyTimeCaddySSL.*.log`. After replacing or
renewing certificate files, run the SSL configuration option again and provide
both paths.
The Caddy service runs as `NetworkService`; its local application data is kept
in `storage\caddy`.

NSSM service output is kept separate from Laravel application logs:

```text
storage\logs\windows-service\EasyTimeLaravel.out.log
storage\logs\windows-service\EasyTimeLaravel.err.log
storage\logs\windows-service\EasyTimeCentralQueue.out.log
storage\logs\windows-service\EasyTimeCentralQueue.err.log
storage\logs\windows-service\EasyTimeTenantQueue.out.log
storage\logs\windows-service\EasyTimeTenantQueue.err.log
```

The PHP built-in server writes request lines to the stdout log. A daily
scheduled task requests NSSM to rotate service output; NSSM creates timestamped
archives when it next receives output. The task removes timestamped archives
from previous dates. Laravel application logs use `laravel-YYYY-MM-DD.log`
files and keep only the current day's file (`LOG_DAILY_DAYS=1`), deleting older
dated files when logging starts on a new day. Rerun
`Scripts\manage_services.bat` to install or update the daily service-log task,
which rotates the Laravel and both queue worker services. The task is removed
when uninstalling the services.

## 4. Remove the service

Choose **Uninstall Laravel, queue, and HTTPS services** in
`Scripts\manage_services.bat`. This also removes `EasyTimeCaddySSL` and the HTTPS
firewall rule if SSL was configured. You can also remove the Laravel service
manually from an elevated PowerShell,
using the same NSSM executable:

```powershell
$nssm = 'C:\Tools\nssm\win64\nssm.exe'
& $nssm stop EasyTimeLaravel
& $nssm remove EasyTimeLaravel confirm
Remove-NetFirewallRule -DisplayName 'EasyTime Laravel 4015'
```

Replace `4015` with the port from `.env`. Removing the service does not delete
the application files or database.
