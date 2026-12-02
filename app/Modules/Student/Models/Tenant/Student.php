<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\IAM\Models\Tenant\ParentalConsent;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Student\States\StudentLifecycleState;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\ModelStates\HasStates;

/**
 * Student (Tenant DB model — Core learner profile; zero raw Aadhaar storage).
 *
 * @property int $id
 * @property int $primary_campus_id
 * @property int|null $user_id
 * @property string $admission_number
 * @property string $sr_number
 * @property StudentLifecycleState $lifecycle_state
 * @property string $full_name
 * @property Carbon $date_of_birth
 * @property string $gender
 * @property string|null $photo_s3_path
 * @property string|null $apaar_id
 * @property string|null $apaar_id_hash
 * @property Carbon|null $apaar_verified_at
 * @property string|null $udise_pen
 * @property Carbon|null $udise_pen_verified_at
 * @property string|null $social_category
 * @property bool|null $bpl_status
 * @property string|null $blood_group
 * @property Carbon $effective_join_on
 * @property Carbon|null $effective_leaving_on
 */
class Student extends TenantModel
{
    use HasStates;
    use SoftDeletes;

    protected $table = 'students';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'apaar_id',
        'apaar_id_hash',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'primary_campus_id',
        'user_id',
        'admission_number',
        'sr_number',
        'lifecycle_state',
        'full_name',
        'date_of_birth',
        'gender',
        'photo_s3_path',
        'apaar_id',
        'apaar_id_hash',
        'apaar_verified_at',
        'udise_pen',
        'udise_pen_verified_at',
        'social_category',
        'bpl_status',
        'blood_group',
        'effective_join_on',
        'effective_leaving_on',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'primary_campus_id' => 'integer',
            'user_id' => 'integer',
            'lifecycle_state' => StudentLifecycleState::class,
            'date_of_birth' => 'date',
            'apaar_id' => 'encrypted',
            'apaar_verified_at' => 'datetime',
            'udise_pen_verified_at' => 'datetime',
            'bpl_status' => 'boolean',
            'effective_join_on' => 'date',
            'effective_leaving_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function primaryCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'primary_campus_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<StudentEnrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'student_id')->orderByDesc('academic_session_id');
    }

    /**
     * @return BelongsToMany<Guardian, $this>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student', 'student_id', 'guardian_id')
            ->withPivot(['relationship', 'is_primary_payer', 'is_emergency_contact'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<StudentDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class, 'student_id');
    }

    /**
     * @return HasMany<CertificateIssue, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(CertificateIssue::class, 'student_id')->orderByDesc('issued_at');
    }

    /**
     * @return HasMany<ParentalConsent, $this>
     */
    public function parentalConsents(): HasMany
    {
        return $this->hasMany(ParentalConsent::class, 'student_id');
    }
}
