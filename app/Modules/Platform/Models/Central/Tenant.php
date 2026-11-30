<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralConnection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * Tenant (Central DB model)
 *
 * Represents a registered Institution in the Central Control DB.
 * Each Tenant maps to exactly one per-institution MySQL database.
 *
 * Table: tenants (Central DB)
 *
 * AGENTS.md Rule 1: Explicitly uses CentralConnection; NEVER apply BelongsToTenant.
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use CentralConnection;
    use HasDatabase;
    use HasDomains;

    /**
     * @var string
     */
    protected $keyType = 'string';

    /**
     * @var bool
     */
    public $incrementing = false;

    /**
     * Mass-assignable attributes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'organisation_id',
        'slug',
        'name',
        'tenancy_db_name',
        'tenancy_mode',
        'status',
        'is_demo_sandbox',
        'data',
    ];

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organisation_id' => 'integer',
            'is_demo_sandbox' => 'boolean',
            'data' => 'array',
        ];
    }

    /**
     * Columns stored directly on the tenants table (outside the `data` JSON bag).
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'organisation_id',
            'slug',
            'name',
            'tenancy_db_name',
            'tenancy_mode',
            'status',
            'is_demo_sandbox',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    /**
     * @return HasMany<TenantSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'tenant_id');
    }

    /**
     * @return HasMany<TenantFeatureFlag, $this>
     */
    public function featureFlags(): HasMany
    {
        return $this->hasMany(TenantFeatureFlag::class, 'tenant_id');
    }

    /**
     * @return HasMany<TenantWebhookRoute, $this>
     */
    public function webhookRoutes(): HasMany
    {
        return $this->hasMany(TenantWebhookRoute::class, 'tenant_id');
    }

    /**
     * @return HasMany<CentralMessageCreditAllocation, $this>
     */
    public function creditAllocations(): HasMany
    {
        return $this->hasMany(CentralMessageCreditAllocation::class, 'tenant_id');
    }

    /**
     * @return HasMany<TenantMigrationRun, $this>
     */
    public function migrationRuns(): HasMany
    {
        return $this->hasMany(TenantMigrationRun::class, 'tenant_id');
    }
}
