<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Student\Contracts\DuesClearanceCheckerInterface;
use App\Modules\Student\Exceptions\OutstandingDuesException;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use InvalidArgumentException;

/**
 * Initiates Transfer Certificate (TC) issuance via Stage 5 Maker-Checker ApprovalService
 * after validating financial dues clearance via DuesClearanceCheckerInterface.
 */
class RequestTransferCertificateAction
{
    public const ACTION_TYPE = 'student.tc_issue';

    public function __construct(
        private readonly ApprovalService $approvalService,
        private readonly DuesClearanceCheckerInterface $duesClearanceChecker,
    ) {}

    public function execute(
        Student $student,
        StudentEnrollment $enrollment,
        CertificateTemplate $tcTemplate,
        int $makerUserId,
        string $leavingReason,
        string $effectiveLeavingOn,
        bool $waiverApproved = false,
    ): int {
        if ($tcTemplate->certificate_type !== 'tc') {
            throw new InvalidArgumentException('Template must have certificate_type = tc.');
        }

        if (trim($leavingReason) === '') {
            throw new InvalidArgumentException('Leaving reason is mandatory for Transfer Certificate requests.');
        }

        $dues = $this->duesClearanceChecker->checkStudentDues((int) $student->id);
        if (!$waiverApproved && (!$dues['cleared'] || $dues['balance_paisa'] > 0)) {
            throw new OutstandingDuesException(
                "Cannot issue Transfer Certificate for [{$student->admission_number}]: outstanding dues of {$dues['balance_paisa']} paisa require settlement or Principal waiver."
            );
        }

        return $this->approvalService->submitByUserId(
            makerUserId: $makerUserId,
            approvableType: Student::class,
            approvableId: (int) $student->id,
            actionType: self::ACTION_TYPE,
            payload: [
                'student_id' => (int) $student->id,
                'student_enrollment_id' => (int) $enrollment->id,
                'certificate_template_id' => (int) $tcTemplate->id,
                'leaving_reason' => trim($leavingReason),
                'effective_leaving_on' => $effectiveLeavingOn,
                'dues_balance_paisa' => $dues['balance_paisa'],
            ],
            makerReason: trim($leavingReason),
            campusId: (int) $enrollment->campus_id,
        );
    }
}
