<?php

declare(strict_types=1);

namespace App\Modules\Student\Models\Tenant;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SessionRolloverBatch (Tenant DB model — Audit record for Academic Session Rollover).
 *
 * @property int $id
 * @property int $source_session_id
 * @property int $target_session_id
 * @property int|null $campus_id
 * @property string|null $bus_batch_id
 * @property int $promoted_count
 * @property int $detained_count
 * @property int $alumni_count
 * @property int $arrears_carried_paisa
 * @property string $status
 * @property int $executed_by_user_id
 * @property Carbon|null $completed_at
 */
class SessionRolloverBatch extends TenantModel
{
    protected $table = 'session_rollover_batches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'source_session_id',
        'target_session_id',
        'campus_id',
        'bus_batch_id',
        'promoted_count',
        'detained_count',
        'alumni_count',
        'arrears_carried_paisa',
        'status',
        'executed_by_user_id',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_session_id' => 'integer',
            'target_session_id' => 'integer',
            'campus_id' => 'integer',
            'promoted_count' => 'integer',
            'detained_count' => 'integer',
            'alumni_count' => 'integer',
            'arrears_carried_paisa' => 'integer',
            'executed_by_user_id' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function sourceSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'source_session_id');
    }

    /**
     * @return BelongsTo<AcademicSession, $this>
     */
    public function targetSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'target_session_id');
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by_user_id');
    }
}
