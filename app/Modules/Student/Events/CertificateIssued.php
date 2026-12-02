<?php

declare(strict_types=1);

namespace App\Modules\Student\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CertificateIssued
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $certificateIssueId,
        public readonly int $studentId,
        public readonly string $certificateType,
        public readonly string $serialNumber,
    ) {}
}
