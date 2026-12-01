<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * AcademicCalendarEvent (Tenant DB model — Holidays, Exam Windows, PTMs, Vacations).
 *
 * @property int $id
 * @property int|null $campus_id
 * @property int $academic_session_id
 * @property string $title
 * @property string $event_type
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $is_instructional_day
 */
class AcademicCalendarEvent extends TenantModel
{
    protected $table = 'academic_calendar_events';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'title',
        'event_type',
        'starts_on',
        'ends_on',
        'is_instructional_day',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_instructional_day' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }
}
