<?php

declare(strict_types=1);

namespace App\Modules\IAM\Policies;

use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;

class ApprovalRequestPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo('approvals.view') || $actor->hasPermissionTo('approval.decide');
    }

    public function view(User $actor, ApprovalRequest $request): bool
    {
        return $this->viewAny($actor) || (int) $request->maker_user_id === (int) $actor->id;
    }

    public function decide(User $actor, ApprovalRequest $request): bool
    {
        if ((int) $request->maker_user_id === (int) $actor->id) {
            return false;
        }

        return $actor->hasPermissionTo('approval.decide');
    }

    public function update(User $actor, ApprovalRequest $request): bool
    {
        return false;
    }

    public function delete(User $actor, ApprovalRequest $request): bool
    {
        return false;
    }
}
