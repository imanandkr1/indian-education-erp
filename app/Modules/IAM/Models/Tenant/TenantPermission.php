<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Support\Database\TenantConnection;
use Spatie\Permission\Models\Permission as BasePermission;

/**
 * Tenant-scoped Spatie Permission pinned strictly to TenantConnection (`permissions`).
 */
class TenantPermission extends BasePermission
{
    use TenantConnection;

    protected $table = 'permissions';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $attributes['guard_name'] ??= 'web';

        parent::__construct($attributes);

        $this->table = 'permissions';
    }
}
