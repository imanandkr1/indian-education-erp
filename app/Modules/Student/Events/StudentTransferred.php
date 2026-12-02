<?php

declare(strict_types=1);

namespace App\Modules\Student\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StudentTransferred
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $studentId,
        public readonly int $certificateIssueId,
        public readonly string $serialNumber,
    ) {}
}
