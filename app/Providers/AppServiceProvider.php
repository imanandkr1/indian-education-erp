<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\TenantsMigrateCommand;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register the Resumable Tenant-wise Migration Runner Artisan command.
        if ($this->app->runningInConsole()) {
            $this->commands([
                TenantsMigrateCommand::class,
            ]);
        }
    }
}
