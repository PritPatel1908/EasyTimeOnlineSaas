<?php

declare(strict_types=1);

use App\Models\Central\User as CentralUser;
use App\Models\Tenant\User as TenantUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tenant.{tenant}.dashboard', function (TenantUser $user, string $tenant): bool {
    return (string) tenant('id') === $tenant
        && Auth::guard('tenant')->user()?->is($user) === true;
});

Broadcast::channel('tenant.{tenant}.users.{userId}.notifications', function (TenantUser $user, string $tenant, string $userId): bool {
    return (string) tenant('id') === $tenant
        && (string) $user->getAuthIdentifier() === $userId
        && Auth::guard('tenant')->user()?->is($user) === true;
});

Broadcast::channel('central.users.{userId}.notifications', function (CentralUser $user, string $userId): bool {
    return tenant('id') === null
        && (string) $user->getAuthIdentifier() === $userId
        && Auth::guard('web')->user()?->is($user) === true;
});
