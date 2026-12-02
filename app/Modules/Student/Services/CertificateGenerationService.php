<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Student\Events\CertificateIssued;
use App\Modules\Student\Events\StudentTransferred;
use App\Modules\Student\Exceptions\UnsafeCertificateTemplateException;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\States\TransferredState;
use App\Support\Pdf\PdfRendererInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use LogicException;

/**
 * Dynamic Bilingual Certificate Engine (TC, Bonafide, Character, ID Card).
 *
 * Safeguard #2 (XSS / SSRF Hardening):
 *  - Rejects dangerous tags (<script>, <iframe>, <object>, <embed>, <svg>, inline on* handlers)
 *    and remote http(s):// or file:// URLs inside certificate templates.
 *  - Escapes ALL interpolated placeholders with htmlspecialchars(..., ENT_QUOTES, 'UTF-8') via e().
 *  - Wraps PDF HTML inside strict CSP `<meta>` header with Noto Sans Devanagari support.
 *  - Generates verification_token via bin2hex(random_bytes(32)).
 */
class CertificateGenerationService
{
    public function __construct(
        private readonly PdfRendererInterface $pdfRenderer,
        private readonly NumberSequenceService $sequenceService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly CampusQueryService $campusQueryService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @throws UnsafeCertificateTemplateException
     */
    public function assertTemplateSafe(string $htmlTemplate): void
    {
        $disallowedPatterns = [
            '/<\s*script\b/i' => '<script> tags are prohibited in certificate templates.',
            '/<\s*iframe\b/i' => '<iframe> tags are prohibited in certificate templates.',
            '/<\s*object\b/i' => '<object> tags are prohibited in certificate templates.',
            '/<\s*embed\b/i' => '<embed> tags are prohibited in certificate templates.',
            '/<\s*applet\b/i' => '<applet> tags are prohibited in certificate templates.',
            '/<\s*svg\b/i' => '<svg> tags are prohibited in certificate templates.',
            '/<\s*link\b/i' => 'External <link> tags are prohibited in certificate templates.',
            '/<\s*meta\b/i' => 'Custom <meta> tags are prohibited in certificate templates.',
            '/<\s*form\b/i' => '<form> tags are prohibited in certificate templates.',
            '/\bon[a-z]+\s*=/i' => 'Inline DOM event handlers (on*=) are prohibited in certificate templates.',
            '/(?:javascript|vbscript)\s*:/i' => 'Script URI schemes are prohibited in certificate templates.',
            '/data\s*:\s*text\/html/i' => 'data:text/html URIs are prohibited in certificate templates.',
            '/(?:src|href|action|poster)\s*=\s*["\']?\s*(?:https?:|file:|\/\/)/i' => 'Remote http(s)://, protocol-relative, and file:// asset URLs are prohibited in certificate templates.',
            '/url\(\s*["\']?\s*(?:https?:|file:|\/\/)/i' => 'Remote CSS url() asset references are prohibited in certificate templates.',
        ];

        foreach ($disallowedPatterns as $pattern => $message) {
            if (preg_match($pattern, $htmlTemplate) === 1) {
                throw new UnsafeCertificateTemplateException($message);
            }
        }
    }

    /**
     * Render sanitized bilingual HTML document with strict CSP & escaped placeholder values.
     *
     * @param  array<string, string|int|null>  $variables
     */
    public function renderHtml(CertificateTemplate $template, array $variables): string
    {
        $this->assertTemplateSafe($template->html_template);

        $replacements = [];
        foreach ($variables as $key => $val) {
            $replacements['{{'.$key.'}}'] = e((string) ($val ?? ''));
        }

        $body = strtr($template->html_template, $replacements);

        return implode("\n", [
            '<!DOCTYPE html>',
            '<html lang="'.e($template->locale).'">',
            '<head>',
            '<meta charset="utf-8">',
            '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:; font-src data:;">',
            '<style>',
            'body { font-family: "Noto Sans Devanagari", "Noto Sans", sans-serif; color: #111827; margin: 24px; line-height: 1.5; }',
            '.cert-frame { border: 2px solid #1e3a8a; padding: 24px; }',
            '</style>',
            '</head>',
            '<body>',
            $body,
            '</body>',
            '</html>',
        ]);
    }

    /**
     * Issue a standard non-TC certificate (`bonafide`, `character`, `id_card`).
     *
     * @param  array<string, string|int|null>  $extraVariables
     */
    public function issueStandardCertificate(
        Student $student,
        StudentEnrollment $enrollment,
        CertificateTemplate $template,
        int $actorUserId,
        ?string $actorRole = null,
        array $extraVariables = [],
    ): CertificateIssue {
        if ($template->certificate_type === 'tc') {
            throw new LogicException('Transfer Certificates (TC) must be issued via Maker-Checker RequestTransferCertificateAction.');
        }

        return $this->generateAndPersistCertificate(
            student: $student,
            enrollment: $enrollment,
            template: $template,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            extraVariables: $extraVariables,
            approvalRequestId: null,
        );
    }

    /**
     * Issue a Transfer Certificate atomically after Checker approval, close active enrollment,
     * and transition Student lifecycle state -> Transferred.
     *
     * @param  array<string, mixed>  $payload
     */
    public function finalizeApprovedTransferCertificate(
        int $studentId,
        int $enrollmentId,
        int $templateId,
        int $checkerUserId,
        ?string $checkerRole,
        int $approvalRequestId,
        array $payload,
    ): CertificateIssue {
        /** @var Student $student */
        $student = Student::query()->whereKey($studentId)->lockForUpdate()->firstOrFail();
        /** @var StudentEnrollment $enrollment */
        $enrollment = StudentEnrollment::query()->whereKey($enrollmentId)->lockForUpdate()->firstOrFail();
        /** @var CertificateTemplate $template */
        $template = CertificateTemplate::query()->whereKey($templateId)->firstOrFail();

        if ($template->certificate_type !== 'tc') {
            throw new InvalidArgumentException('Selected CertificateTemplate must be of type [tc].');
        }

        $leavingOn = (string) ($payload['effective_leaving_on'] ?? now()->toDateString());
        $leavingReason = (string) ($payload['leaving_reason'] ?? 'Parent transfer request');

        $issue = $this->generateAndPersistCertificate(
            student: $student,
            enrollment: $enrollment,
            template: $template,
            actorUserId: $checkerUserId,
            actorRole: $checkerRole,
            extraVariables: [
                'leaving_reason' => $leavingReason,
                'effective_leaving_on' => $leavingOn,
            ],
            approvalRequestId: $approvalRequestId,
        );

        $enrollment->update([
            'enrollment_status' => 'transferred',
            'closed_on' => $leavingOn,
        ]);

        $student->effective_leaving_on = Carbon::parse($leavingOn);
        $student->lifecycle_state->transitionTo(TransferredState::class);
        $student->save();

        event(new StudentTransferred(
            studentId: (int) $student->id,
            certificateIssueId: (int) $issue->id,
            serialNumber: $issue->serial_number,
        ));

        return $issue;
    }

    public function applyApprovedCancellation(
        int $certificateIssueId,
        int $checkerUserId,
        ?string $checkerRole,
        int $approvalRequestId,
        string $reason,
    ): CertificateIssue {
        /** @var CertificateIssue $issue */
        $issue = CertificateIssue::query()->whereKey($certificateIssueId)->lockForUpdate()->firstOrFail();

        if ($issue->status === 'cancelled') {
            throw new LogicException("Certificate [{$issue->serial_number}] is already cancelled.");
        }

        $issue->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancellation_reason' => trim($reason),
            'approval_request_id' => $approvalRequestId,
        ]);

        $this->auditChainService->recordTenantAudit(
            eventType: 'certificate_cancelled',
            payload: [
                'certificate_issue_id' => (int) $issue->id,
                'serial_number' => $issue->serial_number,
                'approval_request_id' => $approvalRequestId,
                'reason' => trim($reason),
            ],
            actorUserId: $checkerUserId,
            actorRole: $checkerRole,
            campusId: (int) $issue->campus_id,
            auditableType: CertificateIssue::class,
            auditableId: (int) $issue->id,
        );

        return $issue->refresh();
    }

    /**
     * @param  array<string, string|int|null>  $extraVariables
     */
    private function generateAndPersistCertificate(
        Student $student,
        StudentEnrollment $enrollment,
        CertificateTemplate $template,
        int $actorUserId,
        ?string $actorRole,
        array $extraVariables,
        ?int $approvalRequestId,
    ): CertificateIssue {
        $serialNumber = $this->sequenceService->nextCertificateSerial($template->certificate_type);
        $verificationToken = bin2hex(random_bytes(32));

        $unit = $this->academicLookupService->resolveUnitById((int) $enrollment->academic_unit_id);
        $session = $this->academicLookupService->findSessionSummary((int) $enrollment->academic_session_id);
        $primaryGuardian = $student->guardians()->orderByPivot('is_primary_payer', 'desc')->first();

        $institutionName = $this->campusQueryService->getInstitutionName();
        $campusName = 'Campus #'.$enrollment->campus_id;
        foreach ($this->campusQueryService->activeCampuses() as $campus) {
            if ((int) $campus->id === (int) $enrollment->campus_id) {
                $campusName = $campus->name;
                break;
            }
        }

        $variables = array_merge([
            'student_name' => $student->full_name,
            'guardian_name' => $primaryGuardian !== null ? $primaryGuardian->full_name : '',
            'dob' => $student->date_of_birth->format('d-m-Y'),
            'dob_in_words' => $student->date_of_birth->format('jS F Y'),
            'admission_number' => $student->admission_number,
            'sr_number' => $student->sr_number,
            'apaar_id' => $student->apaar_id ? ('XXXX-'.substr($student->apaar_id, -4)) : '—',
            'udise_pen' => $student->udise_pen ?? '—',
            'last_class' => $unit['name'] ?? '',
            'session_code' => $session['session_code'] ?? '',
            'institution_name' => $institutionName,
            'campus_name' => $campusName,
            'serial_number' => $serialNumber,
            'verification_token' => $verificationToken,
            'issue_date' => now()->format('d-m-Y'),
            'leaving_reason' => '',
            'effective_leaving_on' => '',
        ], $extraVariables);

        $renderedHtml = $this->renderHtml($template, $variables);
        $pdfBytes = $this->pdfRenderer->renderHtmlToPdf($renderedHtml, ['format' => 'A4']);

        $relativePath = sprintf('certificates/students/%d/%s.pdf', $student->id, $serialNumber);
        Storage::disk('tenant_s3')->put($relativePath, $pdfBytes, ['visibility' => 'private']);

        return DB::connection('tenant')->transaction(function () use (
            $student,
            $enrollment,
            $template,
            $serialNumber,
            $verificationToken,
            $relativePath,
            $actorUserId,
            $actorRole,
            $approvalRequestId,
        ): CertificateIssue {
            /** @var CertificateIssue $issue */
            $issue = CertificateIssue::query()->create([
                'campus_id' => $enrollment->campus_id,
                'student_id' => $student->id,
                'student_enrollment_id' => $enrollment->id,
                'certificate_template_id' => $template->id,
                'serial_number' => $serialNumber,
                'verification_token' => $verificationToken,
                'status' => 'issued',
                's3_path' => $relativePath,
                'issued_by_user_id' => $actorUserId,
                'issued_at' => now(),
                'approval_request_id' => $approvalRequestId,
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: $template->certificate_type === 'tc' ? 'transfer_certificate_issued' : 'certificate_issued',
                payload: [
                    'certificate_issue_id' => (int) $issue->id,
                    'certificate_type' => $template->certificate_type,
                    'serial_number' => $serialNumber,
                    'student_id' => (int) $student->id,
                    'approval_request_id' => $approvalRequestId,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: (int) $enrollment->campus_id,
                auditableType: CertificateIssue::class,
                auditableId: (int) $issue->id,
            );

            event(new CertificateIssued(
                certificateIssueId: (int) $issue->id,
                studentId: (int) $student->id,
                certificateType: $template->certificate_type,
                serialNumber: $serialNumber,
            ));

            return $issue;
        });
    }
}
