<?php

declare(strict_types=1);

use App\Modules\IAM\Providers\IamServiceProvider;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\SuperAdminPanelProvider;
use App\Providers\Filament\TenantAdminPanelProvider;
use App\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    PlatformServiceProvider::class,
    IamServiceProvider::class,
    SuperAdminPanelProvider::class,
    TenantAdminPanelProvider::class,
];
