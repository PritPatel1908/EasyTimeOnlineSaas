# Windows IIS and PHP FastCGI setup

The IIS site must point to this project's `public` directory, not the project
root. The checked-in [`public/web.config`](./public/web.config) sends Laravel
routes to `index.php` while serving existing static files directly.

## Server prerequisites

1. Install IIS with the **CGI** role service.
2. Install the IIS **URL Rewrite** module.
   In IIS Manager, select the **server** node, open **URL Rewrite** >
   **View Server Variables**, and allow `HTTP_AUTHORIZATION` and
   `HTTP_X_XSRF_TOKEN`. The site's rewrite rules preserve these headers for
   Laravel; IIS requires them to be allow-listed at the server level.
3. Install a supported x64, non-thread-safe PHP build matching the version in
   `composer.json` (PHP 8.3 or newer within the declared constraint). Enable the
   PHP extensions required by Composer and the application.
4. In IIS Manager, register `php-cgi.exe` as a FastCGI application and add a
   `*.php` handler mapping to that executable. Do not map PHP requests to
   `php.exe`.
5. Create an application pool with **.NET CLR version: No Managed Code** and
   **Integrated** pipeline mode. Set the website's physical path to
   `D:\Sites\EasyTimeOnlineSaas\public` (replace this example with the
   deployment path) and select that application pool. The site's `web.config`
   disables inherited ASP.NET impersonation, which is not needed for PHP and
   otherwise conflicts with Integrated pipeline mode.
6. Add the site's host name and HTTPS certificate in IIS Bindings. Set the
   Laravel `APP_URL` to the HTTPS URL.

FastCGI executable paths and process limits are server-specific, so they are
intentionally not hard-coded in the site's `web.config`. Set the FastCGI
`maxInstances` and request/time limits in IIS for the machine's resources, then
load-test before increasing them; each PHP worker consumes memory and can add
database connections.

## Permissions

Grant the app-pool identity (for example, `IIS AppPool\EasyTimePool`) read and
execute access to the project files. Grant it **Modify** only on Laravel's
runtime directories, `storage` and `bootstrap\cache`. Do not grant write access
to the project root or expose the project root as the IIS site.

## Laravel production settings

- Set `APP_ENV=production`, `APP_DEBUG=false`, and a valid `APP_KEY`.
- Use a production database such as MySQL or PostgreSQL. This SaaS project
  defaults to SQLite in `.env.example`; SQLite is not suitable for concurrent
  production writes.
- Configure production cache, session, queue, and mail drivers, then run the
  application's normal deployment steps (including migrations and config
  caching) with the production environment.
- Run queue workers and the Laravel scheduler as separate managed processes;
  IIS/FastCGI only handles web requests.
- If using the existing Windows service installer, do not leave its
  `EasyTimeLaravel` Artisan web-server service serving the same site. The queue,
  scheduler, and Reverb processes are separate from IIS.

## Reverb / WebSockets

`web.config` handles Laravel HTTP routing only. This application also uses
Laravel Reverb; serving the site through IIS does not proxy WebSocket traffic.
Configure IIS ARR/URL Rewrite and the WebSocket Protocol role service (or another
WebSocket-capable proxy) separately, and proxy secure `wss://` traffic to the
Reverb listener. Restrict WebSocket origins to the application's domains.
