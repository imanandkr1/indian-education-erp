<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralConnection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Exceptions\PermissionAlreadyExists;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Models\Permission as BasePermission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Central-only Spatie Permission pinned strictly to `central` (`platform_permissions`).
 * Bypasses Tenant PermissionRegistrar shared state so Central checks remain safe
 * even when Tenant context is active (e.g., Break-Glass).
 */
class PlatformPermission extends BasePermission
{
    use CentralConnection;

    protected $table = 'platform_permissions';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $attributes['guard_name'] ??= 'platform';

        parent::__construct($attributes);

        $this->table = 'platform_permissions';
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
            throw PermissionAlreadyExists::create((string) $attributes['name'], (string) $attributes['guard_name']);
        }

        return static::on('central')->create($attributes);
    }

    public static function findOrCreate(\BackedEnum|string $name, ?string $guardName = null): PermissionContract
    {
        $resolvedName = $name instanceof \BackedEnum ? (string) $name->value : $name;
        $guardName ??= 'platform';

        return static::on('central')->firstOrCreate([
            'name' => $resolvedName,
            'guard_name' => $guardName,
        ]);
    }

    public static function findByName(\BackedEnum|string $name, ?string $guardName = null): PermissionContract
    {
        $resolvedName = $name instanceof \BackedEnum ? (string) $name->value : $name;
        $guardName ??= 'platform';

        $permission = static::on('central')
            ->with('roles')
            ->where('name', $resolvedName)
            ->where('guard_name', $guardName)
            ->first();

        if (!$permission) {
            throw PermissionDoesNotExist::create($resolvedName, $guardName);
        }

        return $permission;
    }

    public static function findById(int|string $id, ?string $guardName = null): PermissionContract
    {
        $guardName ??= 'platform';

        $permission = static::on('central')
            ->with('roles')
            ->where('id', $id)
            ->where('guard_name', $guardName)
            ->first();

        if (!$permission) {
            throw PermissionDoesNotExist::withId($id, $guardName);
        }

        return $permission;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Collection<int, static>
     */
    protected static function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        $query = static::on('central')->with('roles');

        foreach ($params as $key => $value) {
            $query->where($key, $value);
        }

        /** @var Collection<int, static> $results */
        $results = $onlyOne ? new Collection(array_filter([$query->first()])) : $query->get();

        return $results;
    }

    /**
     * @return BelongsToMany<PlatformRole, $this>
     */
    public function roles(): BelongsToMany
    {
        $registrar = app(PermissionRegistrar::class);

        return $this->belongsToMany(
            PlatformRole::class,
            'platform_role_has_permissions',
            $registrar->pivotPermission,
            $registrar->pivotRole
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
            'platform_model_has_permissions',
            app(PermissionRegistrar::class)->pivotPermission,
            'model_id'
        );
    }
}
