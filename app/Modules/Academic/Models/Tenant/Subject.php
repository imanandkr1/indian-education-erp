<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Subject (Tenant DB model — Instructional discipline with optional DECIMAL(5,2) credit_hours).
 *
 * @property int $id
 * @property int|null $board_id
 * @property string $code
 * @property string $name
 * @property string $subject_type
 * @property bool $has_theory
 * @property bool $has_practical
 * @property string|null $credit_hours
 * @property bool $is_active
 */
class Subject extends TenantModel
{
    protected $table = 'subjects';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'board_id',
        'code',
        'name',
        'subject_type',
        'has_theory',
        'has_practical',
        'credit_hours',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'board_id' => 'integer',
            'has_theory' => 'boolean',
            'has_practical' => 'boolean',
            'credit_hours' => 'decimal:2',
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
     * @return HasMany<SubjectGroupItem, $this>
     */
    public function subjectGroupItems(): HasMany
    {
        return $this->hasMany(SubjectGroupItem::class, 'subject_id');
    }
}
