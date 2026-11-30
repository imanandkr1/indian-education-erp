<?php

declare(strict_types=1);

namespace App\Modules\IAM\Contracts;

use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;

/**
 * Contract implemented by Stage 6-14 domain handlers registered with ApprovalService.
 */
interface ApprovalActionHandler
{
    public function handleApproved(ApprovalRequest $approvalRequest, User $checker): void;
}
