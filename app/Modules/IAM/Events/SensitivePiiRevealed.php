<?php

declare(strict_types=1);

namespace App\Modules\IAM\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SensitivePiiRevealed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $actorUserId,
        public readonly string $subjectType,
        public readonly int $subjectId,
        public readonly string $fieldName,
        public readonly int $auditLogId,
    ) {}
}
