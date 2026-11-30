<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Events\SensitivePiiRevealed;
use App\Modules\IAM\Models\Tenant\User;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * UI Masking & Audited "View Full PII" Reveal Service.
 *
 * Per AGENTS.md Rule 4 & docs/05-role-permission-matrix.md §4:
 *  - Sensitive PII displays masked by default.
 *  - Reveals check RBAC policy, require explicit non-empty `reveal_reason`,
 *    record an immutable SHA-256 `audit_logs` row (`sensitive_pii_revealed`),
 *    and NEVER store the plaintext PII inside the audit payload.
 */
class PiiRevealService
{
    /**
     * Allowed roles per field group matching docs/05-role-permission-matrix.md §4.
     *
     * @var array<string, list<string>>
     */
    private const FIELD_ROLE_ALLOWLIST = [
        'apaar_id' => ['organisation_admin', 'school_admin', 'principal', 'guardian'],
        'social_category' => ['school_admin', 'principal', 'guardian'],
        'bpl_status' => ['school_admin', 'principal', 'accountant', 'guardian'],
        'blood_group' => ['school_admin', 'principal', 'class_teacher', 'guardian'],
        'pan_number' => ['school_admin', 'principal', 'accountant'],
        'bank_account_number' => ['school_admin', 'principal', 'accountant'],
        'salary' => ['school_admin', 'principal', 'accountant'],
        'guardian_contact' => ['school_admin', 'principal', 'accountant', 'class_teacher', 'guardian'],
        'phone' => ['school_admin', 'principal', 'accountant', 'class_teacher', 'guardian'],
        'email' => ['school_admin', 'principal', 'accountant', 'class_teacher', 'guardian'],
    ];

    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    public function maskValue(string $fieldName, ?string $rawValue): string
    {
        if ($rawValue === null || $rawValue === '') {
            return '—';
        }

        return match ($fieldName) {
            'phone', 'guardian_contact' => $this->maskPhone($rawValue),
            'email' => $this->maskEmail($rawValue),
            default => $this->maskTail($rawValue, 4),
        };
    }

    public function maskPhone(string $phone): string
    {
        $len = mb_strlen($phone);
        if ($len <= 4) {
            return str_repeat('•', $len);
        }

        return str_repeat('•', max(4, $len - 4)).mb_substr($phone, -4);
    }

    public function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return $this->maskTail($email, 4);
        }

        [$local, $domain] = explode('@', $email, 2);
        $prefix = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $prefix.'••••@'.$domain;
    }

    public function maskTail(string $value, int $visibleTail = 4): string
    {
        $len = mb_strlen($value);
        if ($len <= $visibleTail) {
            return str_repeat('X', $len);
        }

        return str_repeat('X', $len - $visibleTail).mb_substr($value, -$visibleTail);
    }

    /**
     * Authorize and audit a single sensitive PII field reveal.
     *
     * @throws AuthorizationException|InvalidArgumentException
     */
    public function reveal(
        User $actor,
        string $subjectType,
        int $subjectId,
        string $fieldName,
        string $rawValue,
        string $revealReason,
        ?int $campusId = null,
    ): string {
        if (trim($revealReason) === '') {
            throw new InvalidArgumentException('A non-empty reveal_reason is required to view full PII.');
        }

        if (!$this->canReveal($actor, $fieldName)) {
            throw new AuthorizationException("Actor is not authorized to reveal field [{$fieldName}].");
        }

        $audit = $this->auditChainService->recordTenantAudit(
            eventType: 'sensitive_pii_revealed',
            payload: [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'field_name' => $fieldName,
                'masked_preview' => $this->maskValue($fieldName, $rawValue),
                'reveal_reason' => trim($revealReason),
            ],
            actorUserId: (int) $actor->id,
            actorRole: $actor->getRoleNames()->first(),
            campusId: $campusId ?? $actor->default_campus_id,
            auditableType: $subjectType,
            auditableId: $subjectId,
        );

        event(new SensitivePiiRevealed(
            actorUserId: (int) $actor->id,
            subjectType: $subjectType,
            subjectId: $subjectId,
            fieldName: $fieldName,
            auditLogId: (int) $audit->id,
        ));

        return $rawValue;
    }

    public function canReveal(User $actor, string $fieldName): bool
    {
        $allowedRoles = self::FIELD_ROLE_ALLOWLIST[$fieldName] ?? ['school_admin', 'principal'];

        if ($actor->hasAnyRole($allowedRoles)) {
            return true;
        }

        return $actor->checkPermissionTo("pii.reveal.{$fieldName}");
    }
}
