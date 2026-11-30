<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Api\V1;

use App\Modules\IAM\Models\Tenant\TenantPersonalAccessToken;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\IAM\Services\TwoFactorRolePolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;

/**
 * Tenant API v1 Authentication Controller (Sanctum + TOTP Step-Up 2FA).
 *
 * All error envelopes follow docs/10-api-documentation.md §1 with zero PII echoed.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly TwoFactorRolePolicyService $twoFactorPolicy,
        private readonly AuditChainService $auditChainService,
        private readonly PiiRevealService $piiRevealService,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:80'],
        ]);

        /** @var User|null $user */
        $user = User::query()
            ->where(function ($query) use ($validated): void {
                $query->where('email', $validated['identifier'])
                    ->orWhere('phone', $validated['identifier']);
            })
            ->first();

        if (!$user || !$user->is_active || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'status' => 'error',
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Authentication failed. Check your credentials.',
            ], 401);
        }

        if ($this->twoFactorPolicy->hasConfirmedTwoFactor($user)) {
            $challengeToken = Str::random(64);
            Cache::put(
                $this->challengeCacheKey($challengeToken),
                [
                    'user_id' => $user->id,
                    'device_name' => $validated['device_name'],
                ],
                now()->addMinutes(5),
            );

            return response()->json([
                'status' => 'ok',
                'data' => [
                    'requires_2fa' => true,
                    'challenge_token' => $challengeToken,
                ],
            ]);
        }

        if ($this->twoFactorPolicy->requiresTwoFactor($user)) {
            return response()->json([
                'status' => 'error',
                'code' => 'TWO_FACTOR_SETUP_REQUIRED',
                'message' => 'Two-factor authentication must be configured before API access.',
            ], 403);
        }

        return $this->issueTokenResponse($user, $validated['device_name']);
    }

    public function verifyTwoFactor(Request $request, Google2FA $google2FA): JsonResponse
    {
        $validated = $request->validate([
            'challenge_token' => ['required', 'string'],
            'otp_code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        $cacheKey = $this->challengeCacheKey($validated['challenge_token']);
        /** @var array<string, mixed>|null $challenge */
        $challenge = Cache::get($cacheKey);

        if (
            !is_array($challenge)
            || !isset($challenge['user_id'], $challenge['device_name'])
            || !is_int($challenge['user_id'])
            || !is_string($challenge['device_name'])
        ) {
            return response()->json([
                'status' => 'error',
                'code' => 'INVALID_CHALLENGE',
                'message' => 'Two-factor challenge token is invalid or expired.',
            ], 401);
        }

        /** @var User|null $user */
        $user = User::query()->find($challenge['user_id']);
        $secret = $user?->getAppAuthenticationSecret();

        if (!$user || !$user->is_active || !is_string($secret) || !$google2FA->verifyKey($secret, $validated['otp_code'], 8)) {
            return response()->json([
                'status' => 'error',
                'code' => 'INVALID_OTP_CODE',
                'message' => 'Invalid verification code.',
            ], 401);
        }

        Cache::forget($cacheKey);

        return $this->issueTokenResponse($user, $challenge['device_name']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'status' => 'ok',
            'data' => [
                'user' => $this->serializeUserSummary($user),
            ],
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var TenantPersonalAccessToken|null $currentToken */
        $currentToken = $user->currentAccessToken();
        $deviceName = $currentToken instanceof TenantPersonalAccessToken ? $currentToken->name : 'api-client';
        $abilities = $currentToken instanceof TenantPersonalAccessToken ? $currentToken->abilities : ['*'];

        $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 480));
        $newToken = $user->createToken($deviceName, $abilities ?: ['*'], $expiresAt);

        if ($currentToken instanceof TenantPersonalAccessToken) {
            $currentToken->delete();
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'token' => $newToken->plainTextToken,
                'expires_at' => $expiresAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            ],
        ]);
    }

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof TenantPersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    private function issueTokenResponse(User $user, string $deviceName): JsonResponse
    {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 480));
        $abilities = $user->getAllPermissions()->pluck('name')->values()->all();
        $token = $user->createToken($deviceName, $abilities ?: ['*'], $expiresAt);

        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditChainService->recordTenantAudit(
            eventType: 'api_login_succeeded',
            payload: [
                'device_name' => $deviceName,
                'user_id' => $user->id,
            ],
            actorUserId: (int) $user->id,
            actorRole: $user->getRoleNames()->first(),
            campusId: $user->default_campus_id,
            auditableType: User::class,
            auditableId: (int) $user->id,
        );

        return response()->json([
            'status' => 'ok',
            'data' => [
                'requires_2fa' => false,
                'token' => $token->plainTextToken,
                'expires_at' => $expiresAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'user' => $this->serializeUserSummary($user),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUserSummary(User $user): array
    {
        $campusIds = $user->campuses()->pluck('campuses.id')->map(fn ($id): int => (int) $id)->all();
        if ($user->default_campus_id && !in_array((int) $user->default_campus_id, $campusIds, true)) {
            array_unshift($campusIds, (int) $user->default_campus_id);
        }

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email_masked' => $this->piiRevealService->maskValue('email', $user->email),
            'phone_masked' => $this->piiRevealService->maskValue('phone', $user->phone),
            'roles' => $user->getRoleNames()->values()->all(),
            'default_campus_id' => $user->default_campus_id,
            'campus_ids' => array_values(array_unique($campusIds)),
            'two_factor_enabled' => $this->twoFactorPolicy->hasConfirmedTwoFactor($user),
        ];
    }

    private function challengeCacheKey(string $challengeToken): string
    {
        return 'auth:2fa:challenge:'.hash('sha256', $challengeToken);
    }
}
