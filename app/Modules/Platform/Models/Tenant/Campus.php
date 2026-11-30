<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Campus (Tenant DB model — multi-campus scoping anchor inside Tenant DB).
 */
class Campus extends TenantModel
{
    protected $table = 'campuses';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution_id',
        'code',
        'name',
        'address',
        'is_primary',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'institution_id' => 'integer',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }
}
