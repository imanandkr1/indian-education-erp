<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use App\Modules\Platform\Models\Central\Tenant;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unified SaaS + Standalone Tenant Initialization Middleware.
 *
 * - TENANCY_MODE=standalone: Automatically resolves STANDALONE_TENANT_ID and
 *   initializes TenantConnection/cache/filesystem without per-client code forks.
 * - TENANCY_MODE=saas: Rejects requests arriving on central control domains
 *   and delegates hostname resolution to stancl InitializeTenancyByDomainOrSubdomain.
 */
class InitializeTenancyForMode
{
    public function __construct(
        private readonly InitializeTenancyByDomainOrSubdomain $domainMiddleware,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $mode = (string) config('erp.tenancy_mode', 'saas');

        if ($mode === 'standalone') {
            $standaloneTenantId = config('erp.standalone_tenant_id');

            if (!is_string($standaloneTenantId) || trim($standaloneTenantId) === '' || $standaloneTenantId === 'null') {
                abort(500, 'Standalone tenancy mode requires STANDALONE_TENANT_ID to be configured.');
            }

            /** @var Tenant|null $tenant */
            $tenant = Tenant::on('central')->find($standaloneTenantId);

            if (!$tenant || $tenant->status === 'suspended' || $tenant->status === 'archived') {
                abort(404);
            }

            if (!tenancy()->initialized || tenant('id') !== $tenant->id) {
                tenancy()->initialize($tenant);
            }

            return $next($request);
        }

        // SaaS mode: fail closed if accessed via a central control domain.
        $centralDomains = array_map('strtolower', (array) config('tenancy.central_domains', []));
        $host = strtolower($request->getHost());

        if (in_array($host, $centralDomains, true)) {
            abort(404);
        }

        return $this->domainMiddleware->handle($request, $next);
    }
}
