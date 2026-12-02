<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SubjectEnrollment (Tenant DB model — StudentEnrollment -> Subject mapping).
 *
 * @property int $id
 * @property int $student_enrollment_id
 * @property int $subject_id
 * @property int|null $term_id
 * @property int $term_scope_id
 * @property string $enrollment_type
 * @property string $status
 */
class SubjectEnrollment extends TenantModel
{
    protected $table = 'subject_enrollments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_enrollment_id',
        'subject_id',
        'term_id',
        'enrollment_type',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_enrollment_id' => 'integer',
            'subject_id' => 'integer',
            'term_id' => 'integer',
            'term_scope_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'term_id');
    }
}
