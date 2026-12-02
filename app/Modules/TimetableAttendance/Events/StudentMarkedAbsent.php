<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StudentMarkedAbsent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $campusId,
        public readonly int $sectionId,
        public readonly int $attendanceSessionId,
        public readonly int $studentEnrollmentId,
        public readonly string $attendanceDate,
        public readonly string $attendanceMode,
    ) {}
}
