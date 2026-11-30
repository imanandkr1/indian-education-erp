<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\IAM\Http\Middleware\EnsurePrivilegedTwoFactorAuth;
use App\Support\Tenancy\Middleware\ConfigureTenantSessionCookie;
use App\Support\Tenancy\Middleware\InitializeTenancyForMode;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * School / Tenant Admin Panel (`/admin`) — Institutional Tenant Plane.
 *
 * Auth guard: `web` (User on TenantConnection)
 * Session cookie: `erp_tenant_session` (configured strictly before StartSession)
 * Tenancy: Unified SaaS/Standalone via InitializeTenancyForMode
 * TOTP 2FA: Enforced for privileged roles (Organisation Admin, School Admin, Principal, Accountant).
 */
class TenantAdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Indian Education ERP — School Admin')
            ->login()
            ->profile()
            ->authGuard('web')
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: false)
            ->authenticatedRoutes(function (): void {
                Route::get('/multi-factor-authentication/set-up-required', SetUpRequiredMultiFactorAuthentication::class)
                    ->name('auth.multi-factor-authentication.set-up-required');
            })
            ->colors([
                'primary' => Color::Blue,
            ])
            ->viteTheme('resources/css/filament/tenant/theme.css')
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => tenancy()->initialized && auth('web')->check()
                    ? Blade::render('@livewire(\'tenant.campus-switcher\')')
                    : ''
            )
            ->middleware([
                InitializeTenancyForMode::class,
                ConfigureTenantSessionCookie::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsurePrivilegedTwoFactorAuth::class,
            ]);
    }
}
