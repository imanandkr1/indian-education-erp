<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use Illuminate\Support\Facades\Artisan;

class RunTenantMigrationsAction
{
    public function execute(?string $tenantId = null, bool $resume = false): int
    {
        $arguments = [];

        if ($tenantId !== null && $tenantId !== '') {
            $arguments['--tenants'] = $tenantId;
        }

        if ($resume) {
            $arguments['--resume'] = true;
        }

        return Artisan::call('erp:tenants-migrate', $arguments);
    }
}
