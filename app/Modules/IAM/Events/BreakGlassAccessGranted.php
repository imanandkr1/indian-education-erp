<?php

declare(strict_types=1);

namespace App\Modules\IAM\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BreakGlassAccessGranted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $platformUserId,
        public readonly string $tenantId,
        public readonly string $ticketRef,
        public readonly int $tokenId,
    ) {}
}
