<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * AdmissionApplication (Tenant DB model).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $academic_unit_id
 * @property int|null $admission_enquiry_id
 * @property string $application_number
 * @property string $student_name
 * @property Carbon $date_of_birth
 * @property string $gender
 * @property string $guardian_name
 * @property string $guardian_phone
 * @property string|null $guardian_email
 * @property string $relationship
 * @property string $status
 * @property Carbon|null $submitted_at
 * @property int|null $verified_by_user_id
 * @property Carbon|null $verified_at
 * @property string|null $remarks
 */
class AdmissionApplication extends TenantModel
{
    protected $table = 'admission_applications';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'academic_unit_id',
        'admission_enquiry_id',
        'application_number',
        'student_name',
        'date_of_birth',
        'gender',
        'guardian_name',
        'guardian_phone',
        'guardian_email',
        'relationship',
        'status',
        'submitted_at',
        'verified_by_user_id',
        'verified_at',
        'remarks',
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
            'admission_enquiry_id' => 'integer',
            'date_of_birth' => 'date',
            'submitted_at' => 'datetime',
            'verified_by_user_id' => 'integer',
            'verified_at' => 'datetime',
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

    /**
     * @return BelongsTo<AdmissionEnquiry, $this>
     */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(AdmissionEnquiry::class, 'admission_enquiry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
