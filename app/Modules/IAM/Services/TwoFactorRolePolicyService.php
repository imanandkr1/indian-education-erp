<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\User;

/**
 * Defines TOTP 2FA mandatory enforcement policy across Central & Tenant roles.
 *
 * docs/09-security-architecture.md §1.1:
 *  - Central: All Super Admin (`PlatformUser`) accounts.
 *  - Tenant: Organisation Admin, School Admin, Principal, Accountant.
 */
class TwoFactorRolePolicyService
{
    /**
     * @var list<string>
     */
    public const PRIVILEGED_TENANT_ROLES = [
        'organisation_admin',
        'school_admin',
        'principal',
        'accountant',
    ];

    public function requiresTwoFactor(User|PlatformUser $user): bool
    {
        if ($user instanceof PlatformUser) {
            return true;
        }

        return $user->hasAnyRole(self::PRIVILEGED_TENANT_ROLES);
    }

    public function hasConfirmedTwoFactor(User|PlatformUser $user): bool
    {
        return filled($user->two_factor_secret) && $user->two_factor_confirmed_at !== null;
    }
}
