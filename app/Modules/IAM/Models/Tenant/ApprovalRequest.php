<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ApprovalRequest (Tenant DB — Maker-Checker Workflow Request).
 *
 * Database CHECK (`checker_user_id IS NULL OR checker_user_id <> maker_user_id`)
 * and ApprovalService enforce strict segregation of duties.
 */
class ApprovalRequest extends TenantModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $table = 'approval_requests';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'approvable_type',
        'approvable_id',
        'action_type',
        'maker_user_id',
        'checker_user_id',
        'status',
        'payload_json',
        'maker_reason',
        'checker_reason',
        'decided_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'approvable_id' => 'integer',
            'maker_user_id' => 'integer',
            'checker_user_id' => 'integer',
            'payload_json' => 'array',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'maker_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checker_user_id');
    }
}
