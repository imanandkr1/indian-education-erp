<?php

declare(strict_types=1);

use App\Support\Tenancy\Middleware\ConfigureTenantSessionCookie;
use App\Support\Tenancy\Middleware\InitializeTenancyForMode;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Web Routes (SaaS Domain/Subdomain + Standalone Mode)
|--------------------------------------------------------------------------
*/

Route::middleware([
    InitializeTenancyForMode::class,
    ConfigureTenantSessionCookie::class,
    'web',
])->group(function (): void {
    Route::get('/_tenant/context', function () {
        return response()->json([
            'status' => 'ok',
            'tenant_id' => (string) tenant('id'),
            'tenancy_mode' => config('erp.tenancy_mode'),
        ]);
    })->name('tenant.context');
});
