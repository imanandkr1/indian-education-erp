<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AdmissionEnquiry (Tenant DB model — pre-application prospective lead).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $target_academic_unit_id
 * @property string $student_name
 * @property string $guardian_name
 * @property string $guardian_phone
 * @property string|null $guardian_email
 * @property string $status
 * @property string|null $notes
 */
class AdmissionEnquiry extends TenantModel
{
    protected $table = 'admission_enquiries';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'target_academic_unit_id',
        'student_name',
        'guardian_name',
        'guardian_phone',
        'guardian_email',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'target_academic_unit_id' => 'integer',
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
    public function targetAcademicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'target_academic_unit_id');
    }

    /**
     * @return HasMany<AdmissionApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class, 'admission_enquiry_id');
    }
}
