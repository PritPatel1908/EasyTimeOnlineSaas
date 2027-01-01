<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Realtime updates

Live punches and notification feeds use Laravel Reverb private channels. Run
Reverb and both queue workers in separate terminals:

```bash
php artisan reverb:start
php artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=3600
php artisan queue:work database_tenant --queue=tenant,notifications,import,export,activity-log,processing,low --sleep=3 --tries=3 --timeout=3600
```

Tenant broadcast jobs use `database_tenant:notifications`; central notification
broadcast jobs use `database:default`. Keep the matching queue workers running
for queued broadcasts. Notifications and import-completion updates use
WebSockets only. Live punch popups use WebSockets for immediate delivery and
make one catch-up request when the channel connects. Until the first live-punch
event arrives, a 15-second reconciliation check catches missed events. After
the first event, that check stops. If the channel fails to connect or
disconnects, fallback polling runs every five seconds instead.

Set the `REVERB_*` and `VITE_REVERB_*` values in `.env` for the public WebSocket
host, then rebuild assets with `npm run build`. In production, run Reverb under
a process manager and proxy secure WebSocket traffic (`wss://`) through the
web server. Restrict allowed origins to the app's domains.

## Windows Laravel and queue services

The Windows setup registers Laravel's web server and central/tenant queue
workers as services. Follow the
[Windows Laravel service guide](./WINDOWS_LARAVEL_SERVICE_SETUP.md).

For production web hosting with IIS and PHP FastCGI, use the IIS deployment
guide: [Windows IIS and PHP FastCGI setup](./WINDOWS_IIS_FASTCGI_SETUP.md).

## Queue

# Central jobs

php artisan queue:work database --queue=default

# Tenant jobs (single worker covering all tenant queues used by the app)

QUEUE_NAMES=notifications,import,export,activity-log,processing,low bash queue-worker.sh

# Local development (`composer dev`) also listens on all tenant queues.
# For production, run the worker below under Supervisor or another process manager.

# Alternative explicit command

php artisan queue:work database_tenant --queue=tenant,notifications,import,export,activity-log,processing,low --sleep=3 --tries=3 --timeout=3600

php artisan tenants:run app:check-leave-balance

Queue tables are stored in the central database. Tenant jobs must not be stored in an
individual tenant database: a shared worker reads the central queue first, then initializes
the tenant from the job payload. Restart queue workers after changing queue configuration.
For production or sustained concurrent queue workloads, use MySQL/PostgreSQL for the
application and central queue tables instead of relying on SQLite locking behavior.

## Scheduler

Configure the host cron to run Laravel's scheduler once per minute:

```cron
* * * * * cd /path/to/application && php artisan schedule:run >> /dev/null 2>&1
```

Run `php artisan migrate --force` during deployment to create/update the central cron configuration table.
The tenant Settings > Other Settings > Cronjob page manages Leave Muster, Punch Process,
and Staging Punch Process tasks per tenant. Leave Muster runs daily; punch-processing tasks
can run daily or at a configured minute interval. Daily times use Laravel's `TIMEZONE`
setting. Punch-processing batches are queued on `database_tenant:processing`, so the
existing tenant queue worker processes them. The scheduled Punch Process handles pending
attendance logs already stored in the tenant database and does not fetch logs from DMS; the
scheduler does not start or scale workers.
