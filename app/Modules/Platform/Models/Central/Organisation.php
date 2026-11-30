<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organisation (Central DB model — parent trust/society owning institutions).
 */
class Organisation extends CentralModel
{
    protected $table = 'organisations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'legal_type',
        'contact_email',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Tenant, $this>
     */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'organisation_id');
    }
}
