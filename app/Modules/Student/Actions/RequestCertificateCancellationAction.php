<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use InvalidArgumentException;
use LogicException;

class RequestCertificateCancellationAction
{
    public const ACTION_TYPE = 'student.certificate_cancel';

    public function __construct(
        private readonly ApprovalService $approvalService,
    ) {}

    public function execute(CertificateIssue $issue, int $makerUserId, string $reason): int
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Cancellation reason is mandatory.');
        }

        if ($issue->status === 'cancelled') {
            throw new LogicException("Certificate [{$issue->serial_number}] is already cancelled.");
        }

        return $this->approvalService->submitByUserId(
            makerUserId: $makerUserId,
            approvableType: CertificateIssue::class,
            approvableId: (int) $issue->id,
            actionType: self::ACTION_TYPE,
            payload: [
                'certificate_issue_id' => (int) $issue->id,
                'serial_number' => $issue->serial_number,
                'reason' => trim($reason),
            ],
            makerReason: trim($reason),
            campusId: (int) $issue->campus_id,
        );
    }
}
