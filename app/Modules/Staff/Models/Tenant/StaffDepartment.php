<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * StaffDepartment (Tenant DB model — Institutional staff department directory).
 *
 * @property int $id
 * @property int|null $campus_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class StaffDepartment extends TenantModel
{
    protected $table = 'staff_departments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'code',
        'name',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    /**
     * @return HasMany<StaffMember, $this>
     */
    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class, 'staff_department_id');
    }
}
