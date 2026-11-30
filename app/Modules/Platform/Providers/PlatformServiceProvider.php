<?php

declare(strict_types=1);

namespace App\Modules\Platform\Providers;

use App\Modules\Platform\Models\Central\Organisation;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use App\Modules\Platform\Policies\CampusPolicy;
use App\Modules\Platform\Policies\InstitutionPolicy;
use App\Modules\Platform\Policies\OrganisationPolicy;
use App\Modules\Platform\Policies\TenantPolicy;
use App\Support\Tenancy\ActiveCampusContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ActiveCampusContext::class);
    }

    public function boot(): void
    {
        Gate::policy(Organisation::class, OrganisationPolicy::class);
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Institution::class, InstitutionPolicy::class);
        Gate::policy(Campus::class, CampusPolicy::class);
    }
}
