<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Exceptions;

use RuntimeException;

class OfflineSyncConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reasonCode = 'SYNC_CONFLICT',
    ) {
        parent::__construct($message);
    }
}
