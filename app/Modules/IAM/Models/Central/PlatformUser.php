<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralModel;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\Access\Authorizable;
use SensitiveParameter;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * PlatformUser (Central DB model — authenticates strictly via `platform` guard).
 *
 * Safeguard #2: Role & permission relations explicitly bind to PlatformRole /
 * PlatformPermission (`central` DB) so tenant initialization during Break-Glass
 * never leaks into or breaks Central RBAC lookups.
 */
class PlatformUser extends CentralModel implements AuthenticatableContract, AuthorizableContract, FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    use Authenticatable;
    use Authorizable;
    use HasRoles;

    protected $table = 'platform_users';

    protected string $guard_name = 'platform';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'is_active',
        'email_verified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
        ];
    }

    public function getDefaultGuardName(): string
    {
        return 'platform';
    }

    public function getRoleClass(): string
    {
        return PlatformRole::class;
    }

    public function getPermissionClass(): string
    {
        return PlatformPermission::class;
    }

    /**
     * @return MorphToMany<PlatformRole, $this>
     */
    public function roles(): MorphToMany
    {
        return $this->morphToMany(
            PlatformRole::class,
            'model',
            'platform_model_has_roles',
            'model_id',
            app(PermissionRegistrar::class)->pivotRole
        );
    }

    /**
     * @return MorphToMany<PlatformPermission, $this>
     */
    public function permissions(): MorphToMany
    {
        return $this->morphToMany(
            PlatformPermission::class,
            'model',
            'platform_model_has_permissions',
            'model_id',
            app(PermissionRegistrar::class)->pivotPermission
        );
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $panel->getId() === 'platform';
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => $secret !== null ? now() : null,
        ])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->email;
    }

    /**
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        /** @var array<string>|null */
        return $this->two_factor_recovery_codes;
    }

    /**
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['two_factor_recovery_codes' => $codes])->save();
    }
}
