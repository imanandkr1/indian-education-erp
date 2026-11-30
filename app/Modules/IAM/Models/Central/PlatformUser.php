<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;

/**
 * PlatformUser (Central DB model — Stage 4 Stub)
 *
 * Represents a super-admin or platform operations staff member who
 * authenticates against the central Filament back-office panel.
 *
 * Table: platform_users (Central DB)
 *
 * Stage 4: Minimal stub with Authenticatable contract wired to the
 *           'platform' guard in config/auth.php.
 * Stage 5+: Add full RBAC, 2FA fields, audit hooks, and Filament panel.
 *
 * AGENTS.md Rule 1: Central DB model — uses CentralConnection.
 * AGENTS.md Rule 4: password, remember_token are hidden; never log PII.
 */
class PlatformUser extends CentralModel implements AuthenticatableContract
{
    use Authenticatable;

    /**
     * @var string
     */
    protected $table = 'platform_users';

    /**
     * Hidden attributes — never serialised to arrays/JSON/logs.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Mass-assignable attributes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
    ];

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }
}
