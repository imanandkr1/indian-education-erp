<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Modules\IAM\Http\Middleware\EnsurePrivilegedTwoFactorAuth;
use App\Support\Tenancy\Middleware\ConfigureCentralSessionCookie;
use App\Support\Tenancy\Middleware\PreventPlatformOnTenantDomain;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Super Admin Panel (`/platform`) — Central Control Plane.
 *
 * Auth guard: `platform` (PlatformUser on CentralConnection)
 * Session cookie: `erp_central_session` (configured strictly before StartSession)
 * TOTP 2FA: Mandatory for all PlatformUser accounts.
 */
class SuperAdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('platform')
            ->path('platform')
            ->brandName('Indian Education ERP — Platform')
            ->login()
            ->profile()
            ->authGuard('platform')
            ->authPasswordBroker('platform_users')
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: true)
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->viteTheme('resources/css/filament/super-admin/theme.css')
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\\Filament\\Platform\\Resources')
            ->discoverPages(in: app_path('Filament/Platform/Pages'), for: 'App\\Filament\\Platform\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                PreventPlatformOnTenantDomain::class,
                ConfigureCentralSessionCookie::class,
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
