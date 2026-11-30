<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Support\Database\TenantConnection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum Bearer token model pinned strictly to TenantConnection (`personal_access_tokens`
 * inside each institution's Tenant DB so tokens never cross-authenticate across tenants).
 */
class TenantPersonalAccessToken extends PersonalAccessToken
{
    use TenantConnection;

    protected $table = 'personal_access_tokens';
}
