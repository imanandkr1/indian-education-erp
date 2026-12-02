<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SubstitutionAssigned
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $substitutionAssignmentId,
        public readonly int $campusId,
        public readonly int $timetableSlotId,
        public readonly string $substitutionDate,
        public readonly int $originalStaffId,
        public readonly int $substituteStaffId,
    ) {}
}
