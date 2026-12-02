<?php

declare(strict_types=1);

namespace App\Modules\Student\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Models\Tenant\CertificateTemplate;

class CertificateTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('certificates.view');
    }

    public function view(User $user, ?CertificateTemplate $template = null): bool
    {
        return $user->hasPermissionTo('certificates.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('certificates.issue');
    }

    public function update(User $user, ?CertificateTemplate $template = null): bool
    {
        return $user->hasPermissionTo('certificates.issue');
    }

    public function delete(User $user, ?CertificateTemplate $template = null): bool
    {
        return false;
    }
}
