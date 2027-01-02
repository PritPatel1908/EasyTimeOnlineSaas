<?php

namespace App\Providers;

use App\Exceptions\DeleteBlockedException;
use App\Helpers\DatabaseReferenceChecker;
use App\Listeners\BroadcastNotificationFeed;
use App\Models\Tenant\AttendanceLog;
use App\Services\Tenant\MasterSnapshotService;
use App\Support\TenantCompanyBranding;
use App\Support\TenantPermissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        require base_path('routes/channels.php');

        Event::listen(NotificationSent::class, BroadcastNotificationFeed::class);

        URL::formatHostUsing(static function (string $root, $route): string {
            $routeDomain = $route?->getDomain();
            $generatedHost = parse_url($root, PHP_URL_HOST);
            $centralDomains = array_filter(config('tenancy.central_domains', []));
            $requestHost = request()->getHost();

            if (
                is_string($routeDomain)
                && in_array($routeDomain, $centralDomains, true)
                && in_array($requestHost, $centralDomains, true)
            ) {
                return request()->getSchemeAndHttpHost();
            }

            if (
                ! is_string($routeDomain)
                || ! str_contains($routeDomain, '{tenant}')
                || ! is_string($generatedHost)
            ) {
                return $root;
            }

            $baseDomains = array_filter(config('tenancy.base_domains', []));
            foreach ($baseDomains as $routeBaseDomain) {
                $routeSuffix = '.'.trim((string) $routeBaseDomain, '.');
                if (! str_ends_with($generatedHost, $routeSuffix)) {
                    continue;
                }

                $generatedTenant = substr($generatedHost, 0, -strlen($routeSuffix));
                foreach ($baseDomains as $activeBaseDomain) {
                    $activeSuffix = '.'.trim((string) $activeBaseDomain, '.');
                    if (
                        str_ends_with($requestHost, $activeSuffix)
                        && substr($requestHost, 0, -strlen($activeSuffix)) === $generatedTenant
                    ) {
                        return request()->getSchemeAndHttpHost();
                    }
                }

                return $root;
            }

            return $root;
        });

        if ($this->app->runningInConsole()) {
            DevCommands::artisan(
                'queue:listen --queue=notifications,import,export,activity-log,processing,low --tries=3 --timeout=0',
                'queue',
            );
        }

        TenantPermissions::registerGateHook();

        Event::listen('eloquent.created: *', static function (mixed ...$payload): void {
            $models = $payload[1] ?? [];
            $model = $models[0] ?? null;

            if ($model instanceof Model) {
                app(MasterSnapshotService::class)->captureCreated($model);
            }
        });

        Event::listen('eloquent.updated: *', static function (mixed ...$payload): void {
            $models = $payload[1] ?? [];
            $model = $models[0] ?? null;

            if ($model instanceof Model) {
                app(MasterSnapshotService::class)->captureUpdated($model);
            }
        });

        Event::listen('eloquent.deleting: *', static function (mixed ...$payload): void {
            $models = $payload[1] ?? [];
            $model = $models[0] ?? null;

            if (! $model instanceof Model || $model->getKey() === null) {
                return;
            }

            if ($model instanceof AttendanceLog && ! $model->isForceDeleting()) {
                return;
            }

            $reference = method_exists($model, 'findRelatedRecord')
                ? $model->findRelatedRecord()
                : DatabaseReferenceChecker::findReferences(
                    referencedTable: $model->getTable(),
                    referencedId: $model->getKey(),
                    connectionName: $model->getConnectionName(),
                );

            if ($reference !== null) {
                throw DeleteBlockedException::forModel($model);
            }
        });

        View::composer(['layouts.partials.header', 'partials.topbar'], function (\Illuminate\View\View $view): void {
            $user = Auth::guard('tenant')->user() ?? Auth::user();
            $notifications = $user && method_exists($user, 'unreadNotifications')
                ? $user->unreadNotifications()->limit(5)->get()
                : collect();
            $notificationChannel = '';

            if ($user instanceof \App\Models\Tenant\User && is_string(tenant('id'))) {
                $notificationChannel = 'tenant.'.tenant('id').'.users.'.$user->getAuthIdentifier().'.notifications';
            } elseif ($user instanceof \App\Models\Central\User) {
                $notificationChannel = 'central.users.'.$user->getAuthIdentifier().'.notifications';
            }

            $view->with('adminNotifications', $notifications);
            $view->with('notificationChannel', $notificationChannel);
        });

        View::composer('*', function (\Illuminate\View\View $view): void {
            $tenant = request()->route('tenant');
            if (! is_string($tenant)) {
                $tenant = tenant('id');
            }

            $view->with(
                'companyImageUrls',
                app(TenantCompanyBranding::class)->imageUrls(is_string($tenant) ? $tenant : null),
            );
        });
    }
}
