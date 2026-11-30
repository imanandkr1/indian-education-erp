<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * Tenant User (Tenant DB model — `web` and `sanctum` guards).
 *
 * AGENTS.md Rule 1: Strictly uses TenantConnection; zero tenant_id columns.
 * AGENTS.md Rule 4: Sensitive tokens/secrets are hidden & encrypted.
 */
class User extends TenantModel implements AuthenticatableContract, AuthorizableContract, FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    use Authenticatable;
    use Authorizable;
    use HasApiTokens;
    use HasRoles;
    use Notifiable;
    use SoftDeletes;

    protected $table = 'users';

    protected string $guard_name = 'web';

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
        'default_campus_id',
        'name',
        'email',
        'phone',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'is_active',
        'last_login_at',
        'email_verified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_campus_id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function getDefaultGuardName(): string
    {
        return 'web';
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function defaultCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'default_campus_id');
    }

    /**
     * @return BelongsToMany<Campus, $this>
     */
    public function campuses(): BelongsToMany
    {
        return $this->belongsToMany(Campus::class, 'campus_user', 'user_id', 'campus_id')
            ->withTimestamps();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if ($panel->getId() === 'admin') {
            return $this->hasAnyRole([
                'organisation_admin',
                'school_admin',
                'principal',
                'academic_coordinator',
                'accountant',
                'class_teacher',
                'subject_teacher',
            ]);
        }

        return false;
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
        return (string) ($this->email ?? $this->phone ?? $this->name);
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
