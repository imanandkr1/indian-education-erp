<?php

declare(strict_types=1);

namespace App\Modules\IAM\Providers;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\TenantPersonalAccessToken;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Policies\ApprovalRequestPolicy;
use App\Modules\IAM\Policies\AuditLogPolicy;
use App\Modules\IAM\Policies\PlatformUserPolicy;
use App\Modules\IAM\Policies\UserPolicy;
use App\Modules\IAM\Services\ApprovalService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\IAM\Services\AuditVerificationService;
use App\Modules\IAM\Services\BreakGlassService;
use App\Modules\IAM\Services\ConsentService;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\IAM\Services\TwoFactorRolePolicyService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class IamServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditChainService::class);
        $this->app->singleton(AuditVerificationService::class);
        $this->app->singleton(ApprovalService::class);
        $this->app->singleton(PiiRevealService::class);
        $this->app->singleton(BreakGlassService::class);
        $this->app->singleton(TwoFactorRolePolicyService::class);
        $this->app->singleton(ConsentService::class);
    }

    public function boot(): void
    {
        // Pin Sanctum Bearer token lookup strictly to TenantConnection (`personal_access_tokens`).
        Sanctum::usePersonalAccessTokenModel(TenantPersonalAccessToken::class);

        Gate::policy(PlatformUser::class, PlatformUserPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(ApprovalRequest::class, ApprovalRequestPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
    }
}
