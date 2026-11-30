<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Models\Central\PlatformAuditLog;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Support\Security\HashChainCalculator;
use Carbon\CarbonImmutable;

/**
 * Verifies cryptographic SHA-256 hash chain continuity across Central
 * (`platform_audit_logs`) and Tenant (`audit_logs`) tables.
 */
class AuditVerificationService
{
    /**
     * Verify Central `platform_audit_logs`.
     *
     * @return array{valid: bool, checked_rows: int, error: string|null, failed_row_id: int|null}
     */
    public function verifyCentral(): array
    {
        $expectedPrevious = HashChainCalculator::GENESIS_HASH;
        $checked = 0;

        foreach (PlatformAuditLog::on('central')->orderBy('id')->cursor() as $row) {
            $checked++;

            if (!hash_equals($expectedPrevious, (string) $row->previous_hash)) {
                return [
                    'valid' => false,
                    'checked_rows' => $checked,
                    'failed_row_id' => (int) $row->id,
                    'error' => sprintf(
                        'Chain discontinuity at platform_audit_logs #%d: previous_hash mismatch (possible deleted or inserted row).',
                        $row->id
                    ),
                ];
            }

            $payload = $row->payload_json;
            $occurredAt = CarbonImmutable::parse($row->getRawOriginal('occurred_at'), 'UTC');
            $computed = HashChainCalculator::compute(
                previousHash: (string) $row->previous_hash,
                payload: $payload,
                actorId: $row->platform_user_id,
                occurredAt: $occurredAt,
            );

            if (!hash_equals($computed, (string) $row->row_hash)) {
                return [
                    'valid' => false,
                    'checked_rows' => $checked,
                    'failed_row_id' => (int) $row->id,
                    'error' => sprintf(
                        'Hash tamper detected at platform_audit_logs #%d: row_hash mismatch.',
                        $row->id
                    ),
                ];
            }

            $expectedPrevious = (string) $row->row_hash;
        }

        return [
            'valid' => true,
            'checked_rows' => $checked,
            'failed_row_id' => null,
            'error' => null,
        ];
    }

    /**
     * Verify active Tenant `audit_logs`.
     *
     * @return array{valid: bool, checked_rows: int, error: string|null, failed_row_id: int|null}
     */
    public function verifyActiveTenant(): array
    {
        $expectedPrevious = HashChainCalculator::GENESIS_HASH;
        $checked = 0;

        foreach (AuditLog::query()->orderBy('id')->cursor() as $row) {
            $checked++;

            if (!hash_equals($expectedPrevious, (string) $row->previous_hash)) {
                return [
                    'valid' => false,
                    'checked_rows' => $checked,
                    'failed_row_id' => (int) $row->id,
                    'error' => sprintf(
                        'Chain discontinuity at audit_logs #%d: previous_hash mismatch (possible deleted or inserted row).',
                        $row->id
                    ),
                ];
            }

            $payload = $row->payload_json;
            $occurredAt = CarbonImmutable::parse($row->getRawOriginal('occurred_at'), 'UTC');
            $actorIdentifier = $row->break_glass_actor_id ?? $row->actor_user_id;

            $computed = HashChainCalculator::compute(
                previousHash: (string) $row->previous_hash,
                payload: $payload,
                actorId: $actorIdentifier,
                occurredAt: $occurredAt,
            );

            if (!hash_equals($computed, (string) $row->row_hash)) {
                return [
                    'valid' => false,
                    'checked_rows' => $checked,
                    'failed_row_id' => (int) $row->id,
                    'error' => sprintf(
                        'Hash tamper detected at audit_logs #%d: row_hash mismatch.',
                        $row->id
                    ),
                ];
            }

            $expectedPrevious = (string) $row->row_hash;
        }

        return [
            'valid' => true,
            'checked_rows' => $checked,
            'failed_row_id' => null,
            'error' => null,
        ];
    }
}
