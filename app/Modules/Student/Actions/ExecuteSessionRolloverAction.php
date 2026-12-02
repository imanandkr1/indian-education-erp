<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\Student\Models\Tenant\SessionRolloverBatch;
use App\Modules\Student\Services\SessionRolloverService;

class ExecuteSessionRolloverAction
{
    public function __construct(
        private readonly SessionRolloverService $rolloverService,
    ) {}

    /**
     * @param  array<int, string>  $decisionsByStudentId
     */
    public function execute(
        int $sourceSessionId,
        int $targetSessionId,
        int $actorUserId,
        ?string $actorRole = null,
        ?int $campusId = null,
        array $decisionsByStudentId = [],
    ): SessionRolloverBatch {
        return $this->rolloverService->execute(
            sourceSessionId: $sourceSessionId,
            targetSessionId: $targetSessionId,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            campusId: $campusId,
            decisionsByStudentId: $decisionsByStudentId,
        );
    }
}
