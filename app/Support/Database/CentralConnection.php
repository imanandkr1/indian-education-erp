<?php

declare(strict_types=1);

namespace App\Support\Database;

/**
 * CentralConnection Trait
 *
 * Apply this trait to any Eloquent model that reads/writes the
 * Central Control DB (tenants, domains, platform_users, audit_logs,
 * tenant_migration_runs). Never apply this trait to Tenant DB models.
 *
 * @see CentralModel for the abstract base class.
 */
trait CentralConnection
{
    /**
     * Return the connection name for the Central Control DB.
     *
     * Matches the 'central' key in config/database.php.
     */
    public function getConnectionName(): string
    {
        return 'central';
    }
}
