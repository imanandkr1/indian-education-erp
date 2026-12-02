<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Platform\Services\CampusQueryService;
use InvalidArgumentException;

class SectionService
{
    public function __construct(
        private readonly AcademicLockService $lockService,
        private readonly CampusQueryService $campusQueryService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function save(array $attributes, ?Section $existing = null): Section
    {
        $campusId = (int) ($attributes['campus_id'] ?? ($existing !== null ? $existing->campus_id : 0));
        $sessionId = (int) ($attributes['academic_session_id'] ?? ($existing !== null ? $existing->academic_session_id : 0));

        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or invalid.");
        }

        $this->lockService->assertPeriodUnlocked(
            sessionId: $sessionId,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            campusId: $campusId,
        );

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing->refresh();
        }

        /** @var Section */
        return Section::query()->create($attributes);
    }

    public function assignClassTeacher(int $sectionId, ?int $staffMemberId): Section
    {
        /** @var Section $section */
        $section = Section::query()->findOrFail($sectionId);

        $this->lockService->assertPeriodUnlocked(
            sessionId: (int) $section->academic_session_id,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            campusId: (int) $section->campus_id,
        );

        $section->update(['class_teacher_staff_id' => $staffMemberId]);

        return $section->refresh();
    }
}
