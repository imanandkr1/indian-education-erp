<?php

declare(strict_types=1);

namespace App\Support\Database;

/**
 * TenantConnection Trait
 *
 * Apply this trait to any Eloquent model that reads/writes the
 * per-Institution Tenant DB. The actual database name is switched
 * at runtime by stancl/tenancy's DatabaseTenancyBootstrapper.
 *
 * NEVER apply this trait to Central DB models.
 * NEVER add a `tenant_id` column to tables living in the Tenant DB.
 *
 * @see TenantModel for the abstract base class.
 */
trait TenantConnection
{
    /**
     * Return the connection name for the Tenant DB.
     *
     * Matches the 'tenant' key in config/database.php.
     * stancl/tenancy switches the actual database at runtime.
     */
    public function getConnectionName(): string
    {
        return 'tenant';
    }
}
