<?php

declare(strict_types=1);

namespace App\Modules\Academic\Handlers;

use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\IAM\Contracts\ApprovalActionHandler;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;

/**
 * Invoked synchronously inside ApprovalService::approve() when a distinct Checker
 * approves an `academic.period_unlock` request.
 */
class UnlockAcademicPeriodApprovalHandler implements ApprovalActionHandler
{
    public function __construct(
        private readonly AcademicLockService $academicLockService,
    ) {}

    public function handleApproved(ApprovalRequest $approvalRequest, User $checker): void
    {
        $this->academicLockService->applyApprovedUnlock(
            lockId: (int) $approvalRequest->approvable_id,
            approvalRequestId: (int) $approvalRequest->id,
            checkerUserId: (int) $checker->id,
            checkerRole: $checker->getRoleNames()->first(),
            checkerReason: (string) ($approvalRequest->checker_reason ?? 'Approved via Maker-Checker workflow.'),
        );
    }
}
