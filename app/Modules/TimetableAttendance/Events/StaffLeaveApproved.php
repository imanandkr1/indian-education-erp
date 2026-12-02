<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StaffLeaveApproved
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $staffLeaveRequestId,
        public readonly int $staffMemberId,
        public readonly int $campusId,
        public readonly string $startsOn,
        public readonly string $endsOn,
    ) {}
}
