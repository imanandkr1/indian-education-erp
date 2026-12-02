<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CertificateIssue (Tenant DB model — Issued TC / Bonafide / Character / ID Card).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $student_id
 * @property int $student_enrollment_id
 * @property int $certificate_template_id
 * @property string $serial_number
 * @property string $verification_token
 * @property string $status
 * @property string $s3_path
 * @property int $issued_by_user_id
 * @property Carbon $issued_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property int|null $approval_request_id
 */
class CertificateIssue extends TenantModel
{
    protected $table = 'certificate_issues';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'student_id',
        'student_enrollment_id',
        'certificate_template_id',
        'serial_number',
        'verification_token',
        'status',
        's3_path',
        'issued_by_user_id',
        'issued_at',
        'cancelled_at',
        'cancellation_reason',
        'approval_request_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'student_id' => 'integer',
            'student_enrollment_id' => 'integer',
            'certificate_template_id' => 'integer',
            'issued_by_user_id' => 'integer',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'approval_request_id' => 'integer',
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /**
     * @return BelongsTo<StudentEnrollment, $this>
     */
    public function studentEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /**
     * @return BelongsTo<CertificateTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }
}
