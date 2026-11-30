<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Institution (Tenant DB model — root institution profile).
 */
class Institution extends TenantModel
{
    protected $table = 'institutions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'udise_code',
        'affiliation_code',
        'timezone',
        'default_locale',
        'logo_s3_path',
    ];

    /**
     * @return HasMany<Campus, $this>
     */
    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class, 'institution_id');
    }
}
