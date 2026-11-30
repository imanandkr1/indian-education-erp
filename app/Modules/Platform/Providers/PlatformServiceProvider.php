<?php

declare(strict_types=1);

namespace App\Modules\Platform\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * PlatformServiceProvider
 *
 * Bootstraps the Platform module — the central control plane covering
 * Tenant management, Domain management, Tenant Migration Runner, and
 * central Super-Admin / Platform Ops authentication.
 *
 * Stage 4: Minimal registration harness.
 * Stage 5+: Register Filament panels, policies, routes, and event listeners.
 */
class PlatformServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Stage 5+: bind Platform-module contracts / interfaces here.
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Stage 5+: load routes, views, translations, and event listeners.
    }
}
