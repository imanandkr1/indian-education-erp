<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\SubjectEnrollment;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * StudentEnrollment (Tenant DB model — Per-session placement history).
 *
 * @property int $id
 * @property int $student_id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $academic_unit_id
 * @property int $section_id
 * @property string|null $roll_number
 * @property string $enrollment_status
 * @property Carbon $enrolled_on
 * @property Carbon|null $closed_on
 */
class StudentEnrollment extends TenantModel
{
    protected $table = 'student_enrollments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_id',
        'campus_id',
        'academic_session_id',
        'academic_unit_id',
        'section_id',
        'roll_number',
        'enrollment_status',
        'enrolled_on',
        'closed_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'academic_unit_id' => 'integer',
            'section_id' => 'integer',
            'enrolled_on' => 'date',
            'closed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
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
     * @return BelongsTo<AcademicUnit, $this>
     */
    public function academicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'academic_unit_id');
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    /**
     * @return HasMany<SubjectEnrollment, $this>
     */
    public function subjectEnrollments(): HasMany
    {
        return $this->hasMany(SubjectEnrollment::class, 'student_enrollment_id');
    }
}
