<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GradingScaleBand (Tenant DB model — Non-overlapping DECIMAL(5,2) percentage bands).
 *
 * @property int $id
 * @property int $grading_scale_id
 * @property string $min_percentage
 * @property string $max_percentage
 * @property string $grade_label
 * @property string|null $grade_point
 * @property bool $is_passing
 * @property string|null $remark
 */
class GradingScaleBand extends TenantModel
{
    protected $table = 'grading_scale_bands';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'grading_scale_id',
        'min_percentage',
        'max_percentage',
        'grade_label',
        'grade_point',
        'is_passing',
        'remark',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grading_scale_id' => 'integer',
            'min_percentage' => 'decimal:2',
            'max_percentage' => 'decimal:2',
            'grade_point' => 'decimal:2',
            'is_passing' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GradingScale, $this>
     */
    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }
}
