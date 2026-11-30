<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configures the strict Tenant session cookie (`erp_tenant_session`) and
 * per-tenant Redis session namespace BEFORE StartSession executes on Tenant routes.
 */
class ConfigureTenantSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'uninitialized';

        config([
            'session.cookie' => 'erp_tenant_session',
            'session.domain' => null,
            'session.prefix' => "tenant:{$tenantKey}:session:",
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        Session::forgetDrivers();

        return $next($request);
    }
}
