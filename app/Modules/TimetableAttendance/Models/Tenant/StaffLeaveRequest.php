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
 * StaffLeaveRequest (Tenant DB model — Staff leave workflow triggering substitution checks).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $staff_member_id
 * @property string $leave_type
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string|null $reason
 * @property string $status
 * @property int|null $requested_by_user_id
 * @property int|null $approved_by_user_id
 * @property Carbon|null $approved_at
 * @property string|null $decision_notes
 */
class StaffLeaveRequest extends TenantModel
{
    protected $table = 'staff_leave_requests';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'staff_member_id',
        'leave_type',
        'starts_on',
        'ends_on',
        'reason',
        'status',
        'requested_by_user_id',
        'approved_by_user_id',
        'approved_at',
        'decision_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'staff_member_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'requested_by_user_id' => 'integer',
            'approved_by_user_id' => 'integer',
            'approved_at' => 'datetime',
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
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
