<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Context;

use Illuminate\Support\Facades\Config;
use Spatie\Permission\PermissionRegistrar;

/**
 * Isolates Tenant Spatie RBAC permission cache cleanly per-tenant on
 * TenancyBootstrapped / RevertedToCentralContext.
 *
 * Central `PlatformUser` RBAC uses dedicated `platform_*` models/tables
 * directly on `central` so Central lookups never collide with Tenant RBAC.
 */
class RbacContextSwitcher
{
    public function switchToTenant(string $tenantId): void
    {
        Config::set('permission.cache.key', "tenant:{$tenantId}:spatie.permission.cache");
        $this->refreshRegistrar();
    }

    public function revertToCentral(): void
    {
        Config::set('permission.cache.key', 'spatie.permission.cache');
        $this->refreshRegistrar();
    }

    private function refreshRegistrar(): void
    {
        /** @var PermissionRegistrar $registrar */
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $registrar->initializeCache();
    }
}
