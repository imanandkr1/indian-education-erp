<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * StaffSubjectAllocation (Tenant DB model — Teacher -> Section + Subject workload).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $staff_member_id
 * @property int $section_id
 * @property int $subject_id
 * @property bool $is_class_teacher
 */
class StaffSubjectAllocation extends TenantModel
{
    protected $table = 'staff_subject_allocations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'staff_member_id',
        'section_id',
        'subject_id',
        'is_class_teacher',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'staff_member_id' => 'integer',
            'section_id' => 'integer',
            'subject_id' => 'integer',
            'is_class_teacher' => 'boolean',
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
     * @return BelongsTo<StaffMember, $this>
     */
    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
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
}
