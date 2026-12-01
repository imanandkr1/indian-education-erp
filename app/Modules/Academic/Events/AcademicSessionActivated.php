<?php

declare(strict_types=1);

namespace App\Modules\Academic\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AcademicSessionActivated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $sessionId,
        public readonly string $sessionCode,
        public readonly int $actorUserId,
    ) {}
}
