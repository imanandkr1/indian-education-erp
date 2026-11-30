<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TenantFeatureFlag (Central DB model).
 */
class TenantFeatureFlag extends CentralModel
{
    protected $table = 'tenant_feature_flags';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'module_key',
        'is_enabled',
        'config_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'config_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
