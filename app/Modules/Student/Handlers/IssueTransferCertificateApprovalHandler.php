<?php

declare(strict_types=1);

namespace App\Modules\Student\Handlers;

use App\Modules\IAM\Contracts\ApprovalActionHandler;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Services\CertificateGenerationService;

class IssueTransferCertificateApprovalHandler implements ApprovalActionHandler
{
    public function __construct(
        private readonly CertificateGenerationService $certificateService,
    ) {}

    public function handleApproved(ApprovalRequest $approvalRequest, User $checker): void
    {
        /** @var array<string, mixed> $payload */
        $payload = $approvalRequest->payload_json;

        $this->certificateService->finalizeApprovedTransferCertificate(
            studentId: (int) $payload['student_id'],
            enrollmentId: (int) $payload['student_enrollment_id'],
            templateId: (int) $payload['certificate_template_id'],
            checkerUserId: (int) $checker->id,
            checkerRole: $checker->getRoleNames()->first(),
            approvalRequestId: (int) $approvalRequest->id,
            payload: $payload,
        );
    }
}
