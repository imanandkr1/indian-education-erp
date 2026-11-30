<?php

declare(strict_types=1);

namespace App\Modules\IAM\Exceptions;

use DomainException;

class SelfApprovalException extends DomainException
{
    public static function cannotApproveOwnRequest(int $userId, int $requestId): self
    {
        return new self(
            sprintf('Maker-Checker violation: user [%d] cannot decide their own approval request [%d].', $userId, $requestId)
        );
    }
}
