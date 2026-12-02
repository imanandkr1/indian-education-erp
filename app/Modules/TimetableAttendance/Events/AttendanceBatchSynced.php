<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AttendanceBatchSynced
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $offlineSyncBatchId,
        public readonly string $clientSyncId,
        public readonly int $userId,
        public readonly int $campusId,
        public readonly int $acceptedCount,
        public readonly int $rejectedCount,
    ) {}
}
