<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Section (Tenant DB model — School Section or College Batch/Division, campus-scoped).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $academic_unit_id
 * @property string $name
 * @property int|null $capacity
 * @property int|null $class_teacher_staff_id
 * @property bool $is_active
 */
class Section extends TenantModel
{
    protected $table = 'sections';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'academic_unit_id',
        'name',
        'capacity',
        'class_teacher_staff_id',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'academic_unit_id' => 'integer',
            'capacity' => 'integer',
            'class_teacher_staff_id' => 'integer',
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
}
