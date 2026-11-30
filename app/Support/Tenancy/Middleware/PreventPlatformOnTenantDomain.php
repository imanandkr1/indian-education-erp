<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the `/platform` Super Admin panel ONLY executes on configured
 * Central Control domains and never loads on institutional Tenant hosts.
 */
class PreventPlatformOnTenantDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $centralDomains = array_map('strtolower', (array) config('tenancy.central_domains', []));
        $host = strtolower($request->getHost());

        if (!in_array($host, $centralDomains, true)) {
            abort(404);
        }

        return $next($request);
    }
}
