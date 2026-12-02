<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Models\Tenant;

use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AttendanceRecord (Tenant DB model — Per-student attendance mark within AttendanceSession).
 *
 * @property int $id
 * @property int $attendance_session_id
 * @property int $student_enrollment_id
 * @property string $status
 * @property string|null $remarks
 */
class AttendanceRecord extends TenantModel
{
    protected $table = 'attendance_records';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attendance_session_id',
        'student_enrollment_id',
        'status',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_session_id' => 'integer',
            'student_enrollment_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<AttendanceSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    /**
     * @return BelongsTo<StudentEnrollment, $this>
     */
    public function studentEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }
}
