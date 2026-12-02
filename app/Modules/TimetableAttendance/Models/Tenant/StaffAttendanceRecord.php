<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Models\Tenant;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * StaffAttendanceRecord (Tenant DB model — Daily staff attendance register).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $staff_member_id
 * @property Carbon $attendance_date
 * @property string $status
 * @property string|null $remarks
 * @property int|null $marked_by_user_id
 */
class StaffAttendanceRecord extends TenantModel
{
    protected $table = 'staff_attendance_records';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'staff_member_id',
        'attendance_date',
        'status',
        'remarks',
        'marked_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'staff_member_id' => 'integer',
            'attendance_date' => 'date',
            'marked_by_user_id' => 'integer',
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
     * @return BelongsTo<StaffMember, $this>
     */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by_user_id');
    }
}
