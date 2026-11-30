<?php

declare(strict_types=1);

namespace App\Modules\IAM\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ApprovalDecided
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $approvalRequestId,
        public readonly string $actionType,
        public readonly string $decision,
        public readonly int $checkerUserId,
    ) {}
}
