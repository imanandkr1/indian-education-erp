<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Modules\Platform\Models\Tenant\Campus;
use App\Support\Database\TenantModel;
use App\Support\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * AuditLog (Tenant DB — Append-only SHA-256 hash-chained log).
 *
 * Rejects UPDATE and DELETE mutations unconditionally.
 *
 * @property int $id
 * @property int|null $campus_id
 * @property int|null $actor_user_id
 * @property string|null $actor_role
 * @property int|null $break_glass_actor_id
 * @property string $event_type
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property array<string, mixed> $payload_json
 * @property string $previous_hash
 * @property string $row_hash
 * @property Carbon $occurred_at
 */
class AuditLog extends TenantModel
{
    public $timestamps = false;

    protected $table = 'audit_logs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'campus_id',
        'actor_user_id',
        'actor_role',
        'break_glass_actor_id',
        'event_type',
        'auditable_type',
        'auditable_id',
        'payload_json',
        'previous_hash',
        'row_hash',
        'occurred_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campus_id' => 'integer',
            'actor_user_id' => 'integer',
            'break_glass_actor_id' => 'integer',
            'auditable_id' => 'integer',
            'payload_json' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ImmutableRecordException::forModel(static::class, 'update');
        });

        static::deleting(function (): void {
            throw ImmutableRecordException::forModel(static::class, 'delete');
        });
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
