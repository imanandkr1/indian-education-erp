<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * AttendanceSession (Tenant DB model — Daily or Period register header with Server-Wins lock).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $section_id
 * @property int|null $timetable_slot_id
 * @property string $attendance_mode
 * @property Carbon $attendance_date
 * @property int $taken_by_user_id
 * @property bool $is_finalized
 * @property Carbon|null $finalized_at
 * @property int|null $finalized_by_user_id
 * @property bool $is_locked
 */
class AttendanceSession extends TenantModel
{
    protected $table = 'attendance_sessions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'section_id',
        'timetable_slot_id',
        'attendance_mode',
        'attendance_date',
        'taken_by_user_id',
        'is_finalized',
        'finalized_at',
        'finalized_by_user_id',
        'is_locked',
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
            'timetable_slot_id' => 'integer',
            'attendance_date' => 'date',
            'taken_by_user_id' => 'integer',
            'is_finalized' => 'boolean',
            'finalized_at' => 'datetime',
            'finalized_by_user_id' => 'integer',
            'is_locked' => 'boolean',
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
     * @return BelongsTo<TimetableSlot, $this>
     */
    public function timetableSlot(): BelongsTo
    {
        return $this->belongsTo(TimetableSlot::class, 'timetable_slot_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by_user_id');
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'attendance_session_id');
    }
}
