<?php

declare(strict_types=1);

namespace App\Modules\Academic\Policies;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\IAM\Models\Tenant\User;
use Illuminate\Database\Eloquent\Model;

class AcademicSessionPolicy extends BaseAcademicConfigPolicy
{
    public function update(User $user, ?Model $record = null): bool
    {
        if (!$user->hasPermissionTo('academics.manage')) {
            return false;
        }

        if ($record instanceof AcademicSession && $record->is_locked) {
            return false;
        }

        return true;
    }

    public function activate(User $user, ?AcademicSession $session = null): bool
    {
        if (!$user->hasPermissionTo('academics.manage')) {
            return false;
        }

        return $session === null || !$session->is_locked;
    }
}
