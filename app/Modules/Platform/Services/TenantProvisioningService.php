<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;

class TenantProvisioningService
{
    public function __construct(
        private readonly CreateTenantWithDatabaseAction $createTenantAction,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function provision(array $attributes): Tenant
    {
        /** @var array{name: string, slug: string, domain: string, organisation_id?: int|null, tenancy_mode?: string, is_demo_sandbox?: bool, tenancy_db_name?: string|null, udise_code?: string|null, primary_campus_name?: string, primary_campus_code?: string, feature_flags?: array<string, bool>} $attributes */
        return $this->createTenantAction->execute($attributes);
    }
}
