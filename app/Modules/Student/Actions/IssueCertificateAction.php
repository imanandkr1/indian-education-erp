<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\Services\CertificateGenerationService;

class IssueCertificateAction
{
    public function __construct(
        private readonly CertificateGenerationService $certificateService,
    ) {}

    /**
     * @param  array<string, string|int|null>  $extraVariables
     */
    public function execute(
        Student $student,
        StudentEnrollment $enrollment,
        CertificateTemplate $template,
        int $actorUserId,
        ?string $actorRole = null,
        array $extraVariables = [],
    ): CertificateIssue {
        return $this->certificateService->issueStandardCertificate(
            student: $student,
            enrollment: $enrollment,
            template: $template,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            extraVariables: $extraVariables,
        );
    }
}
