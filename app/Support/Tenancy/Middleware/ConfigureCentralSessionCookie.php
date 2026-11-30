<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configures the strict Central Control Plane session cookie (`erp_central_session`)
 * and Redis session namespace BEFORE StartSession executes on `/platform` routes.
 */
class ConfigureCentralSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        config([
            'session.cookie' => 'erp_central_session',
            'session.domain' => null,
            'session.prefix' => 'central:session:',
            'session.http_only' => true,
            'session.same_site' => 'lax',
        ]);

        Session::forgetDrivers();

        return $next($request);
    }
}
