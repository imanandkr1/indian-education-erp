<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SubjectGroup (Tenant DB model — Reusable curriculum/stream bundle per AcademicUnit).
 *
 * @property int $id
 * @property int $academic_unit_id
 * @property int|null $board_id
 * @property string $name
 * @property string|null $stream_code
 * @property bool $is_active
 */
class SubjectGroup extends TenantModel
{
    protected $table = 'subject_groups';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_unit_id',
        'board_id',
        'name',
        'stream_code',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_unit_id' => 'integer',
            'board_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AcademicUnit, $this>
     */
    public function academicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class, 'academic_unit_id');
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * @return HasMany<SubjectGroupItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SubjectGroupItem::class, 'subject_group_id')->orderBy('display_order');
    }

    /**
     * @return BelongsToMany<Subject, $this>
     */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'subject_group_items', 'subject_group_id', 'subject_id')
            ->withPivot(['is_mandatory', 'display_order'])
            ->withTimestamps()
            ->orderByPivot('display_order');
    }
}
