<?php

declare(strict_types=1);

namespace App\Modules\Academic\Models\Tenant;

use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * AcademicPeriodLock (Tenant DB model — Attendance, Marks & Session-All Locks).
 *
 * Unlocking an active lock requires a Maker-Checker approved `ApprovalRequest`
 * (`action_type = 'academic.period_unlock'`).
 *
 * @property int $id
 * @property int|null $campus_id
 * @property int $academic_session_id
 * @property int|null $term_id
 * @property string $lock_scope
 * @property bool $is_active
 * @property int $locked_by_user_id
 * @property Carbon $locked_at
 * @property int|null $unlocked_by_user_id
 * @property Carbon|null $unlocked_at
 * @property string|null $unlock_reason
 * @property int|null $unlock_approval_request_id
 */
class AcademicPeriodLock extends TenantModel
{
    public const SCOPE_ATTENDANCE = 'attendance';

    public const SCOPE_MARKS = 'marks';

    public const SCOPE_SESSION_ALL = 'session_all';

    protected $table = 'academic_period_locks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'academic_session_id',
        'term_id',
        'lock_scope',
        'is_active',
        'locked_by_user_id',
        'locked_at',
        'unlocked_by_user_id',
        'unlocked_at',
        'unlock_reason',
        'unlock_approval_request_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'academic_session_id' => 'integer',
            'term_id' => 'integer',
            'is_active' => 'boolean',
            'locked_by_user_id' => 'integer',
            'locked_at' => 'datetime',
            'unlocked_by_user_id' => 'integer',
            'unlocked_at' => 'datetime',
            'unlock_approval_request_id' => 'integer',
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

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'term_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function unlockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by_user_id');
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function unlockApprovalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'unlock_approval_request_id');
    }
}
