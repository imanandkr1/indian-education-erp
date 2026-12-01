<?php

declare(strict_types=1);

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Services\AcademicLockService;

class LockAcademicPeriodAction
{
    public function __construct(
        private readonly AcademicLockService $academicLockService,
    ) {}

    public function execute(
        int $sessionId,
        string $lockScope,
        int $actorUserId,
        ?string $actorRole = null,
        ?int $campusId = null,
        ?int $termId = null,
    ): AcademicPeriodLock {
        return $this->academicLockService->lock(
            sessionId: $sessionId,
            lockScope: $lockScope,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            campusId: $campusId,
            termId: $termId,
        );
    }
}
