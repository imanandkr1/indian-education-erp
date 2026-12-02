<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Manages AdmissionEnquiries and AdmissionApplications prior to confirmed Student admission.
 */
class AdmissionsService
{
    public function __construct(
        private readonly NumberSequenceService $sequenceService,
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createEnquiry(array $attributes): AdmissionEnquiry
    {
        $campusId = (int) ($attributes['campus_id'] ?? 0);
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Campus [{$campusId}] is inactive or invalid.");
        }

        /** @var AdmissionEnquiry */
        return AdmissionEnquiry::query()->create(array_merge($attributes, [
            'status' => (string) ($attributes['status'] ?? 'new'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function convertEnquiryToApplication(AdmissionEnquiry $enquiry, array $overrides = []): AdmissionApplication
    {
        if ($enquiry->status === 'closed') {
            throw new LogicException("Closed enquiry [{$enquiry->id}] cannot be converted to an application.");
        }

        return DB::connection('tenant')->transaction(function () use ($enquiry, $overrides): AdmissionApplication {
            $appNumber = $overrides['application_number'] ?? $this->sequenceService->nextApplicationNumber();

            /** @var AdmissionApplication $application */
            $application = AdmissionApplication::query()->create([
                'campus_id' => $overrides['campus_id'] ?? $enquiry->campus_id,
                'academic_session_id' => $overrides['academic_session_id'] ?? $enquiry->academic_session_id,
                'academic_unit_id' => $overrides['academic_unit_id'] ?? $enquiry->target_academic_unit_id,
                'admission_enquiry_id' => $enquiry->id,
                'application_number' => $appNumber,
                'student_name' => $overrides['student_name'] ?? $enquiry->student_name,
                'date_of_birth' => $overrides['date_of_birth'] ?? now()->subYears(6)->toDateString(),
                'gender' => $overrides['gender'] ?? 'male',
                'guardian_name' => $overrides['guardian_name'] ?? $enquiry->guardian_name,
                'guardian_phone' => $overrides['guardian_phone'] ?? $enquiry->guardian_phone,
                'guardian_email' => $overrides['guardian_email'] ?? $enquiry->guardian_email,
                'relationship' => $overrides['relationship'] ?? 'father',
                'status' => 'submitted',
                'submitted_at' => now(),
            ]);

            $enquiry->update(['status' => 'converted']);

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createApplication(array $attributes): AdmissionApplication
    {
        $campusId = (int) ($attributes['campus_id'] ?? 0);
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Campus [{$campusId}] is inactive or invalid.");
        }

        $unitId = (int) ($attributes['academic_unit_id'] ?? 0);
        if ($this->academicLookupService->resolveUnitById($unitId) === null) {
            throw new InvalidArgumentException("AcademicUnit [{$unitId}] does not exist.");
        }

        $appNumber = isset($attributes['application_number']) && trim((string) $attributes['application_number']) !== ''
            ? trim((string) $attributes['application_number'])
            : $this->sequenceService->nextApplicationNumber();

        /** @var AdmissionApplication */
        return AdmissionApplication::query()->create(array_merge($attributes, [
            'application_number' => $appNumber,
            'status' => (string) ($attributes['status'] ?? 'submitted'),
            'submitted_at' => $attributes['submitted_at'] ?? now(),
        ]));
    }

    public function verifyApplication(
        AdmissionApplication $application,
        int $verifierUserId,
        ?string $actorRole = null,
        ?string $remarks = null,
    ): AdmissionApplication {
        if (!in_array($application->status, ['draft', 'submitted'], true)) {
            throw new LogicException("AdmissionApplication [{$application->application_number}] cannot be verified from status [{$application->status}].");
        }

        return DB::connection('tenant')->transaction(function () use ($application, $verifierUserId, $actorRole, $remarks): AdmissionApplication {
            $application->update([
                'status' => 'verified',
                'verified_by_user_id' => $verifierUserId,
                'verified_at' => now(),
                'remarks' => $remarks,
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'admission_application_verified',
                payload: [
                    'admission_application_id' => (int) $application->id,
                    'application_number' => $application->application_number,
                ],
                actorUserId: $verifierUserId,
                actorRole: $actorRole,
                campusId: (int) $application->campus_id,
                auditableType: AdmissionApplication::class,
                auditableId: (int) $application->id,
            );

            return $application->refresh();
        });
    }
}
