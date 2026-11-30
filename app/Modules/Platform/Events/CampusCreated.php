<?php

declare(strict_types=1);

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CampusCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $campusId,
        public readonly int $institutionId,
        public readonly string $code,
    ) {}
}
