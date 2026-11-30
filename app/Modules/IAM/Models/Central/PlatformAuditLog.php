<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralModel;
use App\Support\Exceptions\ImmutableRecordException;
use Illuminate\Support\Carbon;

/**
 * PlatformAuditLog (Central DB — Append-only SHA-256 hash-chained log).
 *
 * Rejects UPDATE and DELETE mutations unconditionally.
 *
 * @property int $id
 * @property int|null $platform_user_id
 * @property string|null $target_tenant_id
 * @property string $event_type
 * @property array<string, mixed> $payload_json
 * @property string $previous_hash
 * @property string $row_hash
 * @property Carbon $occurred_at
 */
class PlatformAuditLog extends CentralModel
{
    public $timestamps = false;

    protected $table = 'platform_audit_logs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'platform_user_id',
        'target_tenant_id',
        'event_type',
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
            'platform_user_id' => 'integer',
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
}
