<?php

declare(strict_types=1);

namespace App\Models;

use App\Modules\IAM\Models\Tenant\User as TenantUser;

/**
 * Compatibility alias forwarding to canonical modular Tenant User model.
 */
class User extends TenantUser {}
