<?php

declare(strict_types=1);

namespace App\Modules\IAM\Policies;

use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;

class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo('audit_logs.view');
    }

    public function view(User $actor, ?AuditLog $log = null): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, ?AuditLog $log = null): bool
    {
        return false;
    }

    public function delete(User $actor, ?AuditLog $log = null): bool
    {
        return false;
    }
}
