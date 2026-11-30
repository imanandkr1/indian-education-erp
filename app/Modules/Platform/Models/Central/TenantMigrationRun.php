<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;

/**
 * TenantMigrationRun (Central DB model)
 *
 * Tracks the per-tenant-per-migration execution history for the
 * Resumable Tenant-wise Migration Runner (`php artisan erp:tenants-migrate`).
 *
 * This append-only log enables:
 *  - Resumability: skip already-completed tenant+migration pairs on re-run
 *  - Failure isolation: a failed tenant does not block other tenants
 *  - Auditability: full execution timeline with error messages
 *
 * Table: tenant_migration_runs (Central DB)
 *
 * AGENTS.md Rule 1: Central DB model — uses CentralConnection.
 * AGENTS.md Rule 6: DDL migrations NEVER use DB::transaction().
 */
class TenantMigrationRun extends CentralModel
{
    /**
     * @var string
     */
    protected $table = 'tenant_migration_runs';

    /**
     * Mass-assignable attributes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'batch_uuid',
        'tenant_id',
        'migration_name',
        'status',
        'attempt_count',
        'error_message',
        'started_at',
        'completed_at',
    ];

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    // Status constants (mirrors the ENUM in the migration).
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_ROLLED_BACK = 'rolled_back';
}
