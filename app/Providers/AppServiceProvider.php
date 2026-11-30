<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\AuditVerifyCommand;
use App\Console\Commands\TenantsMigrateCommand;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                TenantsMigrateCommand::class,
                AuditVerifyCommand::class,
            ]);
        }

        RateLimiter::for('erp-auth', function (Request $request): Limit {
            $identifier = strtolower((string) $request->input('identifier', 'anon'));
            $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'central';

            return Limit::perMinute(10)->by($tenantKey.'|'.$request->ip().'|'.hash('sha256', $identifier));
        });

        RateLimiter::for('erp-api', function (Request $request): Limit {
            $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'central';
            $userId = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(120)->by($tenantKey.'|'.(string) $userId);
        });

        RateLimiter::for('erp-webhook', function (Request $request): Limit {
            $provider = (string) $request->route('provider', 'generic');

            return Limit::perMinute(300)->by($provider.'|'.$request->ip());
        });
    }
}
