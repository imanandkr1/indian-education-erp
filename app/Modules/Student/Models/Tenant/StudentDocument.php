<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\IAM\Models\Tenant\User;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * StudentDocument (Tenant DB model — Private `tenant_s3` document metadata).
 *
 * @property int $id
 * @property int $student_id
 * @property string $document_type
 * @property string $original_filename
 * @property string $s3_path
 * @property string $mime_type
 * @property int $file_size_bytes
 * @property int|null $verified_by_user_id
 * @property Carbon|null $verified_at
 */
class StudentDocument extends TenantModel
{
    protected $table = 'student_documents';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_id',
        'document_type',
        'original_filename',
        's3_path',
        'mime_type',
        'file_size_bytes',
        'verified_by_user_id',
        'verified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'file_size_bytes' => 'integer',
            'verified_by_user_id' => 'integer',
            'verified_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
