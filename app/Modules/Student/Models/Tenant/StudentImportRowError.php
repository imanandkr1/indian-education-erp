<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * StudentImportRowError (Tenant DB model — Zero raw PII row-level error report).
 *
 * @property int $id
 * @property int $student_import_batch_id
 * @property int $row_number
 * @property string|null $column_name
 * @property string $error_code
 * @property string $error_message
 */
class StudentImportRowError extends TenantModel
{
    protected $table = 'student_import_row_errors';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_import_batch_id',
        'row_number',
        'column_name',
        'error_code',
        'error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_import_batch_id' => 'integer',
            'row_number' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StudentImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(StudentImportBatch::class, 'student_import_batch_id');
    }
}
