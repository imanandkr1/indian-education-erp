<?php

declare(strict_types=1);

namespace App\Modules\Staff\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StaffAllocationUpdated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $staffMemberId,
        public readonly int $sectionId,
        public readonly bool $isClassTeacher,
    ) {}
}
