<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PromotionRule (Tenant DB model — Session promotion criteria per AcademicUnit).
 *
 * @property int $id
 * @property int $academic_session_id
 * @property int $from_academic_unit_id
 * @property int|null $to_academic_unit_id
 * @property string $min_attendance_percentage
 * @property string $min_pass_percentage
 * @property bool $is_auto_promote
 */
class PromotionRule extends TenantModel
{
    protected $table = 'promotion_rules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_session_id',
        'from_academic_unit_id',
        'to_academic_unit_id',
        'min_attendance_percentage',
        'min_pass_percentage',
        'is_auto_promote',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_session_id' => 'integer',
            'from_academic_unit_id' => 'integer',
            'to_academic_unit_id' => 'integer',
            'min_attendance_percentage' => 'decimal:2',
            'min_pass_percentage' => 'decimal:2',
            'is_auto_promote' => 'boolean',
        ];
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
    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'from_academic_unit_id');
    }

    /**
     * @return BelongsTo<AcademicUnit, $this>
     */
    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'to_academic_unit_id');
    }
}
