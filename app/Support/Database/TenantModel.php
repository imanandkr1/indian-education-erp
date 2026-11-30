<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Model;

/**
 * TenantModel
 *
 * Abstract base for all Eloquent models that belong to a
 * per-Institution Tenant DB (students, staff, attendance, etc.).
 *
 * All subclasses automatically use the 'tenant' database connection,
 * which stancl/tenancy switches to the correct institutional DB at runtime.
 *
 * Rules:
 *  - NEVER add a `tenant_id` column to Tenant DB tables.
 *  - NEVER reference Central DB models directly from Tenant models.
 *
 * Usage:
 *   class Student extends TenantModel { ... }
 */
abstract class TenantModel extends Model
{
    use TenantConnection;
}
