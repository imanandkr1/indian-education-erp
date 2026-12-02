<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Models\Tenant;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * OfflineSyncBatch (Tenant DB model — Idempotent offline PWA batch sync audit header).
 *
 * @property int $id
 * @property string $client_sync_id
 * @property int $user_id
 * @property int $campus_id
 * @property string $payload_hash
 * @property int $accepted_count
 * @property int $rejected_count
 * @property array<int, array<string, mixed>>|null $conflict_details_json
 * @property Carbon $synced_at
 */
class OfflineSyncBatch extends TenantModel
{
    protected $table = 'offline_sync_batches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'client_sync_id',
        'user_id',
        'campus_id',
        'payload_hash',
        'accepted_count',
        'rejected_count',
        'conflict_details_json',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'campus_id' => 'integer',
            'accepted_count' => 'integer',
            'rejected_count' => 'integer',
            'conflict_details_json' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'campus_id');
    }
}
