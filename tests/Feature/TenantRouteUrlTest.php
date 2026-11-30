<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TenantRouteUrlTest extends TestCase
{
    public function test_named_tenant_routes_keep_the_active_tenant_host(): void
    {
        config([
            'tenancy.base_domains.local' => 'saas.test',
            'tenancy.base_domains.prod' => 'easytimeonline.in',
        ]);
        $request = Request::create('https://indinf.easytimeonline.in:4015/dashboard');
        $this->app->instance('request', $request);
        URL::setRequest($request);

        $url = route('tenant.roles.permissions', [
            'tenant' => 'indinf',
            'role' => 1,
        ]);

        $this->assertSame(
            'https://indinf.easytimeonline.in:4015/roles/1/permissions',
            $url,
        );
    }

    public function test_named_tenant_routes_keep_the_local_tenant_host_in_local_requests(): void
    {
        config([
            'tenancy.base_domains.local' => 'saas.test',
            'tenancy.base_domains.prod' => 'easytimeonline.in',
        ]);
        $request = Request::create('http://indinf.saas.test/dashboard');
        $this->app->instance('request', $request);
        URL::setRequest($request);

        $url = route('tenant.roles.permissions', [
            'tenant' => 'indinf',
            'role' => 1,
        ]);

        $this->assertSame('http://indinf.saas.test/roles/1/permissions', $url);
    }
}
