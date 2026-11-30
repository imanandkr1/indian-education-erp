<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use LogicException;

/**
 * Thrown whenever code attempts to UPDATE or DELETE an append-only record
 * (audit_logs, platform_audit_logs, or financial ledger/receipt tables).
 */
class ImmutableRecordException extends LogicException
{
    public static function forModel(string $modelClass, string $operation): self
    {
        return new self(
            sprintf('Cannot %s immutable append-only record [%s].', $operation, $modelClass)
        );
    }
}
