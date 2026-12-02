<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * TimetableSlot (Tenant DB model — Clash-checked weekly period entry).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $section_id
 * @property int $subject_id
 * @property int $staff_member_id
 * @property int $day_of_week
 * @property int $period_number
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $room_code
 */
class TimetableSlot extends TenantModel
{
    protected $table = 'timetable_slots';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'section_id',
        'subject_id',
        'staff_member_id',
        'day_of_week',
        'period_number',
        'starts_at',
        'ends_at',
        'room_code',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'section_id' => 'integer',
            'subject_id' => 'integer',
            'staff_member_id' => 'integer',
            'day_of_week' => 'integer',
            'period_number' => 'integer',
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
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /**
     * @return BelongsTo<StaffMember, $this>
     */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    /**
     * @return HasMany<SubstitutionAssignment, $this>
     */
    public function substitutions(): HasMany
    {
        return $this->hasMany(SubstitutionAssignment::class, 'timetable_slot_id');
    }
}
