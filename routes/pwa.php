<?php

declare(strict_types=1);

use App\Support\Tenancy\Middleware\ConfigureTenantSessionCookie;
use App\Support\Tenancy\Middleware\InitializeTenancyForMode;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Tenant PWA Routes (Strictly Non-PII Static App Shell)
|--------------------------------------------------------------------------
|
| Safeguard #4 & TEN-02 Cookie Isolation:
|  - Runs InitializeTenancyForMode + ConfigureTenantSessionCookie BEFORE StartSession
|  - Rejects Central control hosts (404)
|  - Embeds ZERO student/guardian PII or Sanctum tokens in rendered HTML
*/
Route::middleware([
    InitializeTenancyForMode::class,
    ConfigureTenantSessionCookie::class,
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
    SubstituteBindings::class,
])->prefix('pwa')->group(function (): void {
    Route::get('/attendance', function () {
        return view('pwa.attendance');
    })->name('pwa.attendance');
});
