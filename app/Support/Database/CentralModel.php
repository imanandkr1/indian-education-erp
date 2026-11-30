<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Model;

/**
 * CentralModel
 *
 * Abstract base for all Eloquent models that belong to the
 * Central Control DB (tenants, domains, platform_users, etc.).
 *
 * All subclasses automatically use the 'central' database connection.
 *
 * Usage:
 *   class Tenant extends CentralModel { ... }
 */
abstract class CentralModel extends Model
{
    use CentralConnection;
}
