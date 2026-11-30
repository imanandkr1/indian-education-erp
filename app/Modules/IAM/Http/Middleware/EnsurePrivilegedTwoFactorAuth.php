<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\TwoFactorRolePolicyService;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces mandatory TOTP 2FA setup for privileged roles
 * (Super Admin, Organisation Admin, School Admin, Principal, Accountant).
 */
class EnsurePrivilegedTwoFactorAuth
{
    public function __construct(
        private readonly TwoFactorRolePolicyService $twoFactorPolicy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Filament::getCurrentPanel()?->getAuthGuard() ?? 'web';
        $user = auth($guard)->user();

        if (!($user instanceof User || $user instanceof PlatformUser)) {
            return $next($request);
        }

        // Exempt the 2FA setup / logout / profile routes themselves to prevent redirect loops.
        if (
            $request->routeIs('*.auth.multi-factor-authentication.*')
            || $request->routeIs('*.auth.logout')
            || $request->routeIs('*.auth.profile')
            || str_contains($request->path(), 'multi-factor-authentication')
        ) {
            return $next($request);
        }

        if (
            $this->twoFactorPolicy->requiresTwoFactor($user)
            && !$this->twoFactorPolicy->hasConfirmedTwoFactor($user)
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'TWO_FACTOR_SETUP_REQUIRED',
                    'message' => 'Two-factor authentication is required for your role.',
                ], 403);
            }

            $setupUrl = Filament::getSetUpRequiredMultiFactorAuthenticationUrl();

            if ($setupUrl !== null) {
                return redirect()->guest($setupUrl);
            }

            $panelId = Filament::getCurrentPanel()?->getId() ?? 'admin';
            if (Route::has("filament.{$panelId}.auth.multi-factor-authentication.set-up-required")) {
                return redirect()->guest(route("filament.{$panelId}.auth.multi-factor-authentication.set-up-required"));
            }

            if (Route::has("filament.{$panelId}.auth.profile")) {
                return redirect()->guest(route("filament.{$panelId}.auth.profile"));
            }

            abort(403, 'Two-factor authentication setup is required for your role.');
        }

        return $next($request);
    }
}
