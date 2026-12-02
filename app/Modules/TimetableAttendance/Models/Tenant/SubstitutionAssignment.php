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
 * SubstitutionAssignment (Tenant DB model — Substitute Allocator assignment).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $timetable_slot_id
 * @property Carbon $substitution_date
 * @property int $original_staff_id
 * @property int $substitute_staff_id
 * @property int $assigned_by_user_id
 * @property array<string, mixed>|null $score_snapshot_json
 * @property string $status
 */
class SubstitutionAssignment extends TenantModel
{
    protected $table = 'substitution_assignments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'timetable_slot_id',
        'substitution_date',
        'original_staff_id',
        'substitute_staff_id',
        'assigned_by_user_id',
        'score_snapshot_json',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'timetable_slot_id' => 'integer',
            'substitution_date' => 'date',
            'original_staff_id' => 'integer',
            'substitute_staff_id' => 'integer',
            'assigned_by_user_id' => 'integer',
            'score_snapshot_json' => 'array',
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
     * @return BelongsTo<TimetableSlot, $this>
     */
    public function timetableSlot(): BelongsTo
    {
        return $this->belongsTo(TimetableSlot::class, 'timetable_slot_id');
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function originalStaff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'original_staff_id');
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function substituteStaff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'substitute_staff_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
