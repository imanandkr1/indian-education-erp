<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralConnection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Exceptions\RoleAlreadyExists;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Spatie\Permission\Models\Role as BaseRole;
use Spatie\Permission\PermissionRegistrar;

/**
 * Central-only Spatie Role pinned strictly to `central` (`platform_roles`).
 * Prevents Central RBAC lookups from ever hitting Tenant DB tables even while
 * a Tenant context is active (e.g., during Break-Glass operations).
 */
class PlatformRole extends BaseRole
{
    use CentralConnection;

    protected $table = 'platform_roles';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $attributes['guard_name'] ??= 'platform';

        parent::__construct($attributes);

        $this->table = 'platform_roles';
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function create(array $attributes = [])
    {
        $attributes['guard_name'] ??= 'platform';

        $existing = static::on('central')
            ->where('name', $attributes['name'])
            ->where('guard_name', $attributes['guard_name'])
            ->first();

        if ($existing) {
            throw RoleAlreadyExists::create((string) $attributes['name'], (string) $attributes['guard_name']);
        }

        return static::on('central')->create($attributes);
    }

    public static function findByName(\BackedEnum|string $name, ?string $guardName = null): RoleContract
    {
        $resolvedName = $name instanceof \BackedEnum ? (string) $name->value : $name;
        $guardName ??= 'platform';

        $role = static::on('central')
            ->where('name', $resolvedName)
            ->where('guard_name', $guardName)
            ->first();

        if (!$role) {
            throw RoleDoesNotExist::named($resolvedName, $guardName);
        }

        return $role;
    }

    public static function findById(int|string $id, ?string $guardName = null): RoleContract
    {
        $guardName ??= 'platform';

        $role = static::on('central')
            ->where('id', $id)
            ->where('guard_name', $guardName)
            ->first();

        if (!$role) {
            throw RoleDoesNotExist::withId($id, $guardName);
        }

        return $role;
    }

    public static function findOrCreate(\BackedEnum|string $name, ?string $guardName = null): RoleContract
    {
        $resolvedName = $name instanceof \BackedEnum ? (string) $name->value : $name;
        $guardName ??= 'platform';

        return static::on('central')->firstOrCreate([
            'name' => $resolvedName,
            'guard_name' => $guardName,
        ]);
    }

    /**
     * @return BelongsToMany<PlatformPermission, $this>
     */
    public function permissions(): BelongsToMany
    {
        $registrar = app(PermissionRegistrar::class);

        return $this->belongsToMany(
            PlatformPermission::class,
            'platform_role_has_permissions',
            $registrar->pivotRole,
            $registrar->pivotPermission
        );
    }

    /**
     * @return MorphToMany<PlatformUser, $this>
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(
            PlatformUser::class,
            'model',
            'platform_model_has_roles',
            app(PermissionRegistrar::class)->pivotRole,
            'model_id'
        );
    }
}
