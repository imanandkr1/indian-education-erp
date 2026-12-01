<?php

declare(strict_types=1);

namespace App\Modules\Academic\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AcademicPeriodUnlocked
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $lockId,
        public readonly int $sessionId,
        public readonly int $approvalRequestId,
        public readonly int $checkerUserId,
    ) {}
}
