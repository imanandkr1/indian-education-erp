<?php

declare(strict_types=1);

namespace App\Modules\Staff\Providers;

use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Policies\StaffDepartmentPolicy;
use App\Modules\Staff\Policies\StaffMemberPolicy;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\Staff\Services\StaffQueryService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class StaffServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StaffDirectoryService::class);
        $this->app->singleton(StaffAllocationService::class);
        $this->app->singleton(StaffQueryService::class);
    }

    public function boot(): void
    {
        Gate::policy(StaffDepartment::class, StaffDepartmentPolicy::class);
        Gate::policy(StaffMember::class, StaffMemberPolicy::class);
    }
}
