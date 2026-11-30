<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\IAM\Exceptions\BreakGlassAuthorizationException;
use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Services\BreakGlassService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates SHA-256 hashed Break-Glass token headers (`X-Break-Glass-Token`)
 * bound strictly to the authenticated `platform` user + active tenant.
 */
class ValidateBreakGlassSession
{
    public function __construct(
        private readonly BreakGlassService $breakGlassService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $platformUser = auth('platform')->user();

        if (!$platformUser instanceof PlatformUser) {
            return response()->json(['status' => 'error', 'code' => 'PLATFORM_UNAUTHENTICATED'], 401);
        }

        $plainToken = (string) $request->header('X-Break-Glass-Token', '');
        $tenantId = (string) ($request->route('tenant_uuid') ?? tenant('id') ?? '');

        if ($plainToken === '' || $tenantId === '') {
            return response()->json(['status' => 'error', 'code' => 'BREAK_GLASS_TOKEN_REQUIRED'], 403);
        }

        try {
            $token = $this->breakGlassService->validateToken($plainToken, (int) $platformUser->id, $tenantId);
            $request->attributes->set('break_glass_token', $token);
        } catch (BreakGlassAuthorizationException) {
            return response()->json(['status' => 'error', 'code' => 'BREAK_GLASS_TOKEN_INVALID'], 403);
        }

        return $next($request);
    }
}
