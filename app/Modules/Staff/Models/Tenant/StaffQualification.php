<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * StaffQualification (Tenant DB model).
 *
 * @property int $id
 * @property int $staff_member_id
 * @property string $degree
 * @property string $institution_name
 * @property int|null $completion_year
 */
class StaffQualification extends TenantModel
{
    protected $table = 'staff_qualifications';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'staff_member_id',
        'degree',
        'institution_name',
        'completion_year',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'staff_member_id' => 'integer',
            'completion_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }
}
