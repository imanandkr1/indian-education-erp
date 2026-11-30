<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Support\Database\TenantConnection;
use Spatie\Permission\Models\Role as BaseRole;

/**
 * Tenant-scoped Spatie Role pinned strictly to TenantConnection (`roles`).
 */
class TenantRole extends BaseRole
{
    use TenantConnection;

    protected $table = 'roles';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $attributes['guard_name'] ??= 'web';

        parent::__construct($attributes);

        $this->table = 'roles';
    }
}
