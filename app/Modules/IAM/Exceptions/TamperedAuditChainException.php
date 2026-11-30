<?php

declare(strict_types=1);

namespace App\Modules\IAM\Exceptions;

use RuntimeException;

class TamperedAuditChainException extends RuntimeException
{
    public static function mismatchAtRow(string $table, int $rowId, string $reason): self
    {
        return new self(
            sprintf('Tamper-evident audit verification failed on [%s] row #%d: %s', $table, $rowId, $reason)
        );
    }
}
