<?php

declare(strict_types=1);

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\IAM\Services\ApprovalService;
use InvalidArgumentException;
use LogicException;

/**
 * Submits a Maker-Checker ApprovalRequest to unlock an active AcademicPeriodLock.
 * Direct unlocking without Checker approval (`checker_user_id !== maker_user_id`) is prohibited.
 */
class RequestAcademicPeriodUnlockAction
{
    public function __construct(
        private readonly ApprovalService $approvalService,
    ) {}

    public function execute(AcademicPeriodLock $lock, int $makerUserId, string $makerReason): int
    {
        if (trim($makerReason) === '') {
            throw new InvalidArgumentException('Reason is mandatory when requesting an Academic Period unlock.');
        }

        if (!$lock->is_active) {
            throw new LogicException("AcademicPeriodLock [{$lock->id}] is not active.");
        }

        return $this->approvalService->submitByUserId(
            makerUserId: $makerUserId,
            approvableType: AcademicPeriodLock::class,
            approvableId: (int) $lock->id,
            actionType: AcademicLockService::UNLOCK_ACTION_TYPE,
            payload: [
                'lock_id' => (int) $lock->id,
                'academic_session_id' => (int) $lock->academic_session_id,
                'term_id' => $lock->term_id,
                'campus_id' => $lock->campus_id,
                'lock_scope' => $lock->lock_scope,
            ],
            makerReason: $makerReason,
            campusId: $lock->campus_id,
        );
    }
}
