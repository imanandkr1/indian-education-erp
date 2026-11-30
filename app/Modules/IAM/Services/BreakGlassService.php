<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Events\BreakGlassAccessGranted;
use App\Modules\IAM\Exceptions\BreakGlassAuthorizationException;
use App\Modules\IAM\Models\Central\BreakGlassToken;
use App\Modules\IAM\Models\Central\PlatformUser;
use Illuminate\Support\Str;

/**
 * Audited Break-Glass Emergency Diagnostic Access Service.
 *
 * Safeguard #3:
 *  - Stores SHA-256 token hash only (`platform_break_glass_tokens`), bound to
 *    exact `platform_user_id` + `tenant_id` with `<= 60 min` TTL & instant revocation.
 *  - Writes immutable linked SHA-256 audit entries to BOTH Central
 *    (`platform_audit_logs`) and Target Tenant (`audit_logs`) capturing
 *    `platform_user_id` and `ticket_ref`.
 */
class BreakGlassService
{
    public const MAX_TTL_MINUTES = 60;

    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @return array{plain_token: string, token: BreakGlassToken}
     */
    public function issue(
        PlatformUser $platformUser,
        string $tenantId,
        string $ticketRef,
        string $reason,
        int $ttlMinutes = 30,
    ): array {
        if (!$platformUser->is_active || !$platformUser->hasRole('super_admin')) {
            throw new BreakGlassAuthorizationException('Only active Super Admin accounts may issue Break-Glass tokens.');
        }

        if (trim($ticketRef) === '' || trim($reason) === '') {
            throw new BreakGlassAuthorizationException('Both support ticket_ref and mandatory reason are required.');
        }

        if ($ttlMinutes < 1 || $ttlMinutes > self::MAX_TTL_MINUTES) {
            throw new BreakGlassAuthorizationException(
                sprintf('Break-Glass TTL must be between 1 and %d minutes.', self::MAX_TTL_MINUTES)
            );
        }

        $tenant = tenancy()->find($tenantId);
        if (!$tenant) {
            throw new BreakGlassAuthorizationException("Target tenant [{$tenantId}] not found.");
        }

        $plainToken = 'bg_'.Str::random(56);
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = now()->addMinutes($ttlMinutes);

        $tokenRecord = BreakGlassToken::on('central')->create([
            'platform_user_id' => $platformUser->id,
            'tenant_id' => $tenantId,
            'token_hash' => $tokenHash,
            'ticket_ref' => trim($ticketRef),
            'reason' => trim($reason),
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        // 1. Write Central immutable SHA-256 platform_audit_logs entry.
        $this->auditChainService->recordPlatformAudit(
            eventType: 'break_glass_access_granted',
            payload: [
                'platform_user_id' => $platformUser->id,
                'target_tenant_id' => $tenantId,
                'ticket_ref' => trim($ticketRef),
                'reason' => trim($reason),
                'token_id' => $tokenRecord->id,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            platformUserId: (int) $platformUser->id,
            targetTenantId: $tenantId,
        );

        // 2. Write linked Tenant immutable SHA-256 audit_logs entry inside target tenant DB.
        $previousTenant = tenancy()->initialized ? tenancy()->tenant : null;

        try {
            tenancy()->initialize($tenant);

            $this->auditChainService->recordTenantAudit(
                eventType: 'break_glass_access_granted',
                payload: [
                    'platform_user_id' => $platformUser->id,
                    'ticket_ref' => trim($ticketRef),
                    'reason' => trim($reason),
                    'token_id' => $tokenRecord->id,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
                actorUserId: null,
                actorRole: 'break_glass_super_admin',
                campusId: null,
                auditableType: BreakGlassToken::class,
                auditableId: (int) $tokenRecord->id,
                breakGlassActorId: (int) $platformUser->id,
            );
        } finally {
            tenancy()->end();
            if ($previousTenant) {
                tenancy()->initialize($previousTenant);
            }
        }

        event(new BreakGlassAccessGranted(
            platformUserId: (int) $platformUser->id,
            tenantId: $tenantId,
            ticketRef: trim($ticketRef),
            tokenId: (int) $tokenRecord->id,
        ));

        return [
            'plain_token' => $plainToken,
            'token' => $tokenRecord,
        ];
    }

    public function validateToken(string $plainToken, int $platformUserId, string $tenantId): BreakGlassToken
    {
        $tokenHash = hash('sha256', $plainToken);

        /** @var BreakGlassToken|null $record */
        $record = BreakGlassToken::on('central')
            ->where('token_hash', $tokenHash)
            ->first();

        if (!$record || !$record->isValidFor($platformUserId, $tenantId)) {
            throw new BreakGlassAuthorizationException('Invalid, expired, revoked, or mismatched Break-Glass token.');
        }

        $record->forceFill(['last_used_at' => now()])->save();

        return $record;
    }

    public function revoke(BreakGlassToken $token, PlatformUser $actor, string $reason): void
    {
        $token->forceFill(['revoked_at' => now()])->save();

        $this->auditChainService->recordPlatformAudit(
            eventType: 'break_glass_access_revoked',
            payload: [
                'token_id' => $token->id,
                'target_tenant_id' => $token->tenant_id,
                'ticket_ref' => $token->ticket_ref,
                'revoked_by_platform_user_id' => $actor->id,
                'reason' => trim($reason) ?: 'Manual revocation',
            ],
            platformUserId: (int) $actor->id,
            targetTenantId: $token->tenant_id,
        );
    }
}
