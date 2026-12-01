<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * AcademicSession (Tenant DB model — configurable instructional year dates).
 *
 * @property int $id
 * @property string $session_code
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $is_current
 * @property bool $is_locked
 * @property Carbon|null $locked_at
 */
class AcademicSession extends TenantModel
{
    protected $table = 'academic_sessions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'session_code',
        'name',
        'starts_on',
        'ends_on',
        'is_current',
        'is_locked',
        'locked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
            'is_locked' => 'boolean',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Term, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(Term::class, 'academic_session_id')->orderBy('display_order');
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'academic_session_id');
    }

    /**
     * @return HasMany<PromotionRule, $this>
     */
    public function promotionRules(): HasMany
    {
        return $this->hasMany(PromotionRule::class, 'academic_session_id');
    }

    /**
     * @return HasMany<AcademicCalendarEvent, $this>
     */
    public function calendarEvents(): HasMany
    {
        return $this->hasMany(AcademicCalendarEvent::class, 'academic_session_id');
    }

    /**
     * @return HasMany<AcademicPeriodLock, $this>
     */
    public function periodLocks(): HasMany
    {
        return $this->hasMany(AcademicPeriodLock::class, 'academic_session_id');
    }
}
