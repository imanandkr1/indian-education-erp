<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SubjectGroupItem (Tenant DB model — Subject entry inside a SubjectGroup bundle).
 *
 * @property int $id
 * @property int $subject_group_id
 * @property int $subject_id
 * @property bool $is_mandatory
 * @property int $display_order
 */
class SubjectGroupItem extends TenantModel
{
    protected $table = 'subject_group_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'subject_group_id',
        'subject_id',
        'is_mandatory',
        'display_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_group_id' => 'integer',
            'subject_id' => 'integer',
            'is_mandatory' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SubjectGroup, $this>
     */
    public function subjectGroup(): BelongsTo
    {
        return $this->belongsTo(SubjectGroup::class, 'subject_group_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
