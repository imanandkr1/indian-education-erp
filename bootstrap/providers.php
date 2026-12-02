<?php

declare(strict_types=1);

use App\Modules\Academic\Providers\AcademicServiceProvider;
use App\Modules\IAM\Providers\IamServiceProvider;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Modules\Staff\Providers\StaffServiceProvider;
use App\Modules\Student\Providers\StudentServiceProvider;
use App\Modules\TimetableAttendance\Providers\TimetableAttendanceServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\SuperAdminPanelProvider;
use App\Providers\Filament\TenantAdminPanelProvider;
use App\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    PlatformServiceProvider::class,
    IamServiceProvider::class,
    AcademicServiceProvider::class,
    StaffServiceProvider::class,
    StudentServiceProvider::class,
    TimetableAttendanceServiceProvider::class,
    SuperAdminPanelProvider::class,
    TenantAdminPanelProvider::class,
];
