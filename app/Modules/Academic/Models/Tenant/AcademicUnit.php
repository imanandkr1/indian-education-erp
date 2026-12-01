<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Modules\Academic\Services\AcademicUnitService;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AcademicUnit (Tenant DB model — School "Class" or College "Programme/Level").
 *
 * @property int $id
 * @property int|null $board_id
 * @property int|null $parent_unit_id
 * @property string $unit_type
 * @property string $code
 * @property string $name
 * @property int $display_order
 * @property bool $is_terminal
 */
class AcademicUnit extends TenantModel
{
    protected $table = 'academic_units';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'board_id',
        'parent_unit_id',
        'unit_type',
        'code',
        'name',
        'display_order',
        'is_terminal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'parent_unit_id' => 'integer',
            'display_order' => 'integer',
            'is_terminal' => 'boolean',
        ];
    }

    /**
     * Safeguard #2: Enforce acyclic parent_unit_id even on direct Eloquent saves.
     */
    protected static function booted(): void
    {
        static::saving(function (self $unit): void {
            if ($unit->parent_unit_id !== null) {
                app(AcademicUnitService::class)->assertNoParentCycle(
                    $unit->exists ? (int) $unit->id : null,
                    (int) $unit->parent_unit_id,
                );
            }
        });
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * @return BelongsTo<AcademicUnit, $this>
     */
    public function parentUnit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_unit_id');
    }

    /**
     * @return HasMany<AcademicUnit, $this>
     */
    public function childUnits(): HasMany
    {
        return $this->hasMany(self::class, 'parent_unit_id')->orderBy('display_order');
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'academic_unit_id');
    }

    /**
     * @return HasMany<SubjectGroup, $this>
     */
    public function subjectGroups(): HasMany
    {
        return $this->hasMany(SubjectGroup::class, 'academic_unit_id');
    }

    /**
     * @return HasMany<PromotionRule, $this>
     */
    public function promotionRulesFrom(): HasMany
    {
        return $this->hasMany(PromotionRule::class, 'from_academic_unit_id');
    }

    /**
     * @return HasMany<PromotionRule, $this>
     */
    public function promotionRulesTo(): HasMany
    {
        return $this->hasMany(PromotionRule::class, 'to_academic_unit_id');
    }
}
