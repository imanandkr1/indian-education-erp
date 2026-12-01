<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Board (Tenant DB model — CBSE, ICSE, State Boards, IB, University/Autonomous).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $board_type
 * @property bool $is_active
 */
class Board extends TenantModel
{
    protected $table = 'boards';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'board_type',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AcademicUnit, $this>
     */
    public function academicUnits(): HasMany
    {
        return $this->hasMany(AcademicUnit::class, 'board_id');
    }

    /**
     * @return HasMany<Subject, $this>
     */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'board_id');
    }

    /**
     * @return HasMany<GradingScale, $this>
     */
    public function gradingScales(): HasMany
    {
        return $this->hasMany(GradingScale::class, 'board_id');
    }
}
