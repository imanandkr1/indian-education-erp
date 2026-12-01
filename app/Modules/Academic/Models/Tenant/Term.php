<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Term (Tenant DB model — 1..N ordered terms/quarters/semesters per AcademicSession).
 *
 * @property int $id
 * @property int $academic_session_id
 * @property string $name
 * @property string $term_type
 * @property int $display_order
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $is_locked
 */
class Term extends TenantModel
{
    protected $table = 'terms';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'academic_session_id',
        'name',
        'term_type',
        'display_order',
        'starts_on',
        'ends_on',
        'is_locked',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'academic_session_id' => 'integer',
            'display_order' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_locked' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }
}
