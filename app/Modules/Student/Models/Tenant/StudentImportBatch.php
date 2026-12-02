<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * StudentImportBatch (Tenant DB model — Dry-run & chunked Bus::batch CSV/XLSX import).
 *
 * @property int $id
 * @property int $campus_id
 * @property int $academic_session_id
 * @property int $uploaded_by_user_id
 * @property string $original_filename
 * @property string $s3_path
 * @property string|null $bus_batch_id
 * @property string $status
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $error_rows
 * @property int $imported_rows
 * @property string|null $error_report_s3_path
 */
class StudentImportBatch extends TenantModel
{
    protected $table = 'student_import_batches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'uploaded_by_user_id',
        'original_filename',
        's3_path',
        'bus_batch_id',
        'status',
        'total_rows',
        'valid_rows',
        'error_rows',
        'imported_rows',
        'error_report_s3_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'uploaded_by_user_id' => 'integer',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'error_rows' => 'integer',
            'imported_rows' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * @return HasMany<StudentImportRowError, $this>
     */
    public function rowErrors(): HasMany
    {
        return $this->hasMany(StudentImportRowError::class, 'student_import_batch_id')->orderBy('row_number');
    }
}
