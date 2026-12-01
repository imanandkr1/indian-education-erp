<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * GradingScale (Tenant DB model — Formula/band-driven grading scale).
 *
 * @property int $id
 * @property int|null $board_id
 * @property string $name
 * @property string $scale_type
 * @property bool $is_default
 * @property bool $is_active
 */
class GradingScale extends TenantModel
{
    protected $table = 'grading_scales';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'board_id',
        'name',
        'scale_type',
        'is_default',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * @return HasMany<GradingScaleBand, $this>
     */
    public function bands(): HasMany
    {
        return $this->hasMany(GradingScaleBand::class, 'grading_scale_id')->orderByDesc('min_percentage');
    }
}
