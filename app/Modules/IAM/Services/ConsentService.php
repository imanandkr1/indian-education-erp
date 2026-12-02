<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Models\Tenant\ParentalConsent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manages DPDP Act 2023 / Rules 2025 Section 9 ParentalConsents (`parental_consents`)
 * across institutional processing and communication channels with SHA-256 audit trails.
 */
class ConsentService
{
    /**
     * @var list<string>
     */
    public const CHANNELS = ['push', 'whatsapp', 'dlt_sms', 'portal_processing'];

    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    public function recordConsent(
        int $guardianId,
        int $studentId,
        string $consentCategory,
        string $channel,
        bool $isGranted,
        string $purposeText,
        string $policyVersion = '2026.1',
        string $verificationMethod = 'portal_otp',
        ?int $actorUserId = null,
        ?string $actorRole = null,
        ?int $campusId = null,
    ): int {
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException("Unsupported consent channel [{$channel}].");
        }

        return DB::connection('tenant')->transaction(function () use (
            $guardianId,
            $studentId,
            $consentCategory,
            $channel,
            $isGranted,
            $purposeText,
            $policyVersion,
            $verificationMethod,
            $actorUserId,
            $actorRole,
            $campusId,
        ): int {
            /** @var ParentalConsent $consent */
            $consent = ParentalConsent::query()->updateOrCreate(
                [
                    'guardian_id' => $guardianId,
                    'student_id' => $studentId,
                    'consent_category' => $consentCategory,
                    'channel' => $channel,
                ],
                [
                    'is_granted' => $isGranted,
                    'purpose_text' => $purposeText,
                    'policy_version' => $policyVersion,
                    'verification_method' => $verificationMethod,
                    'granted_at' => $isGranted ? now() : null,
                    'revoked_at' => $isGranted ? null : now(),
                ],
            );

            $this->auditChainService->recordTenantAudit(
                eventType: 'parental_consent_recorded',
                payload: [
                    'parental_consent_id' => (int) $consent->id,
                    'guardian_id' => $guardianId,
                    'student_id' => $studentId,
                    'consent_category' => $consentCategory,
                    'channel' => $channel,
                    'is_granted' => $isGranted,
                    'policy_version' => $policyVersion,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: ParentalConsent::class,
                auditableId: (int) $consent->id,
            );

            return (int) $consent->id;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForGuardian(int $guardianId, ?int $studentId = null): array
    {
        return ParentalConsent::query()
            ->where('guardian_id', $guardianId)
            ->when($studentId !== null, fn ($q) => $q->where('student_id', $studentId))
            ->orderBy('student_id')
            ->orderBy('consent_category')
            ->orderBy('channel')
            ->get()
            ->map(static fn (ParentalConsent $row): array => [
                'id' => (int) $row->id,
                'guardian_id' => (int) $row->guardian_id,
                'student_id' => (int) $row->student_id,
                'consent_category' => $row->consent_category,
                'channel' => $row->channel,
                'is_granted' => (bool) $row->is_granted,
                'purpose_text' => $row->purpose_text,
                'policy_version' => $row->policy_version,
                'verification_method' => $row->verification_method,
                'granted_at' => $row->granted_at?->toIso8601ZuluString(),
                'revoked_at' => $row->revoked_at?->toIso8601ZuluString(),
            ])
            ->values()
            ->all();
    }
}
