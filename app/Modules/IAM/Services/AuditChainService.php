<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Models\Central\PlatformAuditLog;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Support\Security\HashChainCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Append-only SHA-256 Hash-Chained Audit Log Writer.
 *
 * Uses `DB::transaction()` + `ORDER BY id DESC LIMIT 1 FOR UPDATE` on the chain
 * tip to guarantee strict sequential hash continuity under concurrent writes.
 */
class AuditChainService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordTenantAudit(
        string $eventType,
        array $payload,
        ?int $actorUserId = null,
        ?string $actorRole = null,
        ?int $campusId = null,
        ?string $auditableType = null,
        ?int $auditableId = null,
        ?int $breakGlassActorId = null,
    ): AuditLog {
        if (!tenancy()->initialized) {
            throw new RuntimeException('Cannot write Tenant audit log when tenancy is not initialized.');
        }

        return DB::connection('tenant')->transaction(function () use (
            $eventType,
            $payload,
            $actorUserId,
            $actorRole,
            $campusId,
            $auditableType,
            $auditableId,
            $breakGlassActorId,
        ): AuditLog {
            $latest = DB::connection('tenant')
                ->table('audit_logs')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first(['row_hash']);

            $previousHash = $latest ? (string) $latest->row_hash : HashChainCalculator::GENESIS_HASH;
            $occurredAt = CarbonImmutable::now('UTC');
            $actorIdentifier = $breakGlassActorId ?? $actorUserId;

            $rowHash = HashChainCalculator::compute(
                previousHash: $previousHash,
                payload: $payload,
                actorId: $actorIdentifier,
                occurredAt: $occurredAt,
            );

            return AuditLog::query()->create([
                'campus_id' => $campusId,
                'actor_user_id' => $actorUserId,
                'actor_role' => $actorRole,
                'break_glass_actor_id' => $breakGlassActorId,
                'event_type' => $eventType,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableId,
                'payload_json' => $payload,
                'previous_hash' => $previousHash,
                'row_hash' => $rowHash,
                'occurred_at' => $occurredAt,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordPlatformAudit(
        string $eventType,
        array $payload,
        ?int $platformUserId = null,
        ?string $targetTenantId = null,
    ): PlatformAuditLog {
        return DB::connection('central')->transaction(function () use (
            $eventType,
            $payload,
            $platformUserId,
            $targetTenantId,
        ): PlatformAuditLog {
            $latest = DB::connection('central')
                ->table('platform_audit_logs')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first(['row_hash']);

            $previousHash = $latest ? (string) $latest->row_hash : HashChainCalculator::GENESIS_HASH;
            $occurredAt = CarbonImmutable::now('UTC');

            $rowHash = HashChainCalculator::compute(
                previousHash: $previousHash,
                payload: $payload,
                actorId: $platformUserId,
                occurredAt: $occurredAt,
            );

            return PlatformAuditLog::on('central')->create([
                'platform_user_id' => $platformUserId,
                'target_tenant_id' => $targetTenantId,
                'event_type' => $eventType,
                'payload_json' => $payload,
                'previous_hash' => $previousHash,
                'row_hash' => $rowHash,
                'occurred_at' => $occurredAt,
            ]);
        });
    }
}
