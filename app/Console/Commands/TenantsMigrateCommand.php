<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Central\TenantMigrationRun;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * TenantsMigrateCommand — Resumable Tenant-wise Migration Runner
 *
 * Usage:
 *   php artisan erp:tenants-migrate                    # Run all pending tenant migrations
 *   php artisan erp:tenants-migrate --resume           # Skip already-completed pairs
 *   php artisan erp:tenants-migrate --tenants=id1,id2  # Target specific tenants
 *   php artisan erp:tenants-migrate --rollback         # Roll back last batch
 *   php artisan erp:tenants-migrate --stop-on-error    # Halt batch on first tenant failure
 *
 * Design (AGENTS.md Rules 1, 6):
 *  - NEVER wraps DDL in DB::transaction() — MySQL DDL auto-commits.
 *  - Each tenant gets an advisory lock (GET_LOCK) to prevent concurrent runs.
 *  - Per-tenant-per-migration checkpoints are written to tenant_migration_runs.
 *  - Failure of one tenant does NOT block others (unless --stop-on-error).
 *  - Error messages are sanitised before logging (no PII per Rule 4).
 *  - Returns exit code 1 if any tenant failed; 0 if all succeeded.
 */
class TenantsMigrateCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'erp:tenants-migrate
        {--resume : Skip migrations already marked as completed in tenant_migration_runs}
        {--tenants= : Comma-separated list of tenant IDs to target}
        {--batch= : Target a specific batch UUID (for resume/rollback)}
        {--path= : Custom path to tenant migration files (defaults to database/migrations/tenant)}
        {--rollback : Roll back the last migration batch for each tenant}
        {--stop-on-error : Halt the entire batch on the first tenant failure}
        {--lock-timeout=5 : MySQL advisory lock timeout in seconds}';

    /**
     * @var string
     */
    protected $description = 'Resumable, failure-isolated tenant migration runner with per-tenant advisory locks.';

    /**
     * Path to tenant-specific migration files.
     */
    private string $tenantMigrationsPath;

    private bool $hadFailures = false;

    public function handle(): int
    {
        $this->hadFailures = false;
        $customPath = $this->option('path');
        $this->tenantMigrationsPath = is_string($customPath) && $customPath !== ''
            ? $customPath
            : database_path('migrations/tenant');
        $batchUuid = $this->option('batch') ?: (string) Str::uuid();

        $tenants = $this->resolveTenants();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants found.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Running tenant migrations for %d tenant(s). Batch: %s',
            $tenants->count(),
            $batchUuid,
        ));

        $migrationFiles = $this->getMigrationFiles();

        if (empty($migrationFiles) && !$this->option('rollback')) {
            $this->info('No tenant migration files found in '.$this->tenantMigrationsPath);

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $this->processTenant($tenant, $batchUuid, $migrationFiles);

            if ($this->hadFailures && $this->option('stop-on-error')) {
                $this->error('Stopping batch due to --stop-on-error flag.');
                break;
            }
        }

        if ($this->hadFailures) {
            $this->error('One or more tenants failed migration. Check tenant_migration_runs for details.');

            return self::FAILURE;
        }

        $this->info('All tenant migrations completed successfully.');

        return self::SUCCESS;
    }

    /**
     * Resolve the list of tenants to process.
     *
     * @return Collection<int, Tenant>
     */
    private function resolveTenants(): Collection
    {
        /** @var Collection<int, Tenant> $results */
        $results = Tenant::on('central')
            ->when(
                $this->option('tenants'),
                function ($query) {
                    $ids = array_filter(array_map('trim', explode(',', (string) $this->option('tenants'))));

                    return $query->whereIn('id', $ids);
                }
            )
            ->orderBy('id')
            ->get();

        return $results;
    }

    /**
     * Get sorted list of tenant migration files.
     *
     * @return list<string>
     */
    private function getMigrationFiles(): array
    {
        if (!is_dir($this->tenantMigrationsPath)) {
            return [];
        }

        $files = glob($this->tenantMigrationsPath.'/*.php');

        if ($files === false) {
            return [];
        }

        sort($files);

        return $files;
    }

    /**
     * Process a single tenant: acquire advisory lock, run migrations, release lock.
     *
     * @param  list<string>  $migrationFiles
     */
    private function processTenant(Tenant $tenant, string $batchUuid, array $migrationFiles): void
    {
        $lockName = 'erp_migrate_tenant_'.$tenant->id;
        $lockAcquired = false;

        try {
            // Acquire advisory lock to prevent concurrent runs across pods.
            // GET_LOCK is a MySQL function — NEVER inside DB::transaction() (DDL auto-commits).
            $lockTimeout = max(0, (int) $this->option('lock-timeout'));
            $lockResult = DB::connection('central')
                ->selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$lockName, $lockTimeout]);

            $lockAcquired = $lockResult && (int) $lockResult->acquired === 1;

            if (!$lockAcquired) {
                $this->warn(sprintf('[Tenant %s] Could not acquire advisory lock — skipping (another process may be running).', $tenant->id));

                return;
            }

            $this->line(sprintf('[Tenant %s] Lock acquired. Running migrations...', $tenant->id));

            if ($this->option('rollback')) {
                $this->rollbackTenant($tenant, $batchUuid);
            } else {
                $this->migrateTenant($tenant, $batchUuid, $migrationFiles);
            }

        } catch (Throwable $e) {
            $this->hadFailures = true;
            // Sanitise error message — strip any potential PII patterns before logging.
            $safeMessage = $this->sanitizeErrorMessage($e->getMessage());
            Log::error(sprintf('[erp:tenants-migrate] Tenant %s — unexpected error: %s', $tenant->id, $safeMessage));
            $this->error(sprintf('[Tenant %s] Unexpected error — check logs.', $tenant->id));
        } finally {
            // Always release advisory lock.
            if ($lockAcquired) {
                DB::connection('central')
                    ->statement('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
        }
    }

    /**
     * Run pending migrations for a single tenant.
     *
     * @param  list<string>  $migrationFiles
     */
    private function migrateTenant(Tenant $tenant, string $batchUuid, array $migrationFiles): void
    {
        // Switch tenancy context to this tenant's database.
        tenancy()->initialize($tenant);

        try {
            foreach ($migrationFiles as $filePath) {
                $migrationName = basename($filePath, '.php');

                // Resume mode: skip already-completed pairs.
                if ($this->option('resume')) {
                    $existing = TenantMigrationRun::on('central')
                        ->where('tenant_id', $tenant->id)
                        ->where('migration_name', $migrationName)
                        ->where('status', TenantMigrationRun::STATUS_COMPLETED)
                        ->exists();

                    if ($existing) {
                        $this->line(sprintf('  [Tenant %s] Skipping (already completed): %s', $tenant->id, $migrationName));

                        continue;
                    }
                }

                $this->runSingleMigration($tenant, $batchUuid, $migrationName, $filePath);

                if ($this->hadFailures && $this->option('stop-on-error')) {
                    break;
                }
            }
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Execute a single migration file and record the result.
     *
     * AGENTS.md Rule 6: DDL (CREATE TABLE, ALTER TABLE) auto-commits.
     * This method intentionally does NOT use DB::transaction().
     */
    private function runSingleMigration(
        Tenant $tenant,
        string $batchUuid,
        string $migrationName,
        string $filePath,
    ): void {
        $run = TenantMigrationRun::on('central')->firstOrNew([
            'batch_uuid' => $batchUuid,
            'tenant_id' => $tenant->id,
            'migration_name' => $migrationName,
        ]);

        $run->fill([
            'status' => TenantMigrationRun::STATUS_RUNNING,
            'attempt_count' => ($run->attempt_count ?? 0) + 1,
            'started_at' => now(),
            'error_message' => null,
        ])->save();

        try {
            // require returns either an object (anonymous class migration) or void.
            // We use a looser approach compatible with both old and new migration styles.
            $migration = require $filePath;

            if ($migration instanceof Migration) {
                call_user_func([$migration, 'up']);
            } elseif (is_callable([$migration, 'up'])) {
                call_user_func([$migration, 'up']);
            }

            $run->fill([
                'status' => TenantMigrationRun::STATUS_COMPLETED,
                'completed_at' => now(),
            ])->save();

            $this->line(sprintf('  [Tenant %s] Migrated: %s', $tenant->id, $migrationName));

        } catch (Throwable $e) {
            $this->hadFailures = true;
            $safeMessage = $this->sanitizeErrorMessage($e->getMessage());

            $run->fill([
                'status' => TenantMigrationRun::STATUS_FAILED,
                'error_message' => $safeMessage,
                'completed_at' => now(),
            ])->save();

            Log::error(sprintf(
                '[erp:tenants-migrate] Tenant %s — migration failed: %s — %s',
                $tenant->id,
                $migrationName,
                $safeMessage,
            ));

            $this->error(sprintf('  [Tenant %s] FAILED: %s — see tenant_migration_runs for details.', $tenant->id, $migrationName));
        }
    }

    /**
     * Roll back the last migration batch for a tenant.
     */
    private function rollbackTenant(Tenant $tenant, string $batchUuid): void
    {
        // Find completed runs for this tenant (last batch by default, or specified batch).
        $query = TenantMigrationRun::on('central')
            ->where('tenant_id', $tenant->id)
            ->where('status', TenantMigrationRun::STATUS_COMPLETED);

        if ($this->option('batch')) {
            $query->where('batch_uuid', $batchUuid);
        } else {
            // Roll back the most recently completed batch (by auto-increment id, never lexicographic UUID).
            $latestBatch = TenantMigrationRun::on('central')
                ->where('tenant_id', $tenant->id)
                ->where('status', TenantMigrationRun::STATUS_COMPLETED)
                ->orderByDesc('id')
                ->value('batch_uuid');

            if (!$latestBatch) {
                $this->warn(sprintf('[Tenant %s] No completed migrations to roll back.', $tenant->id));

                return;
            }

            $query->where('batch_uuid', $latestBatch);
        }

        $runs = $query->orderByDesc('migration_name')->get();

        if ($runs->isEmpty()) {
            $this->warn(sprintf('[Tenant %s] No runs to roll back.', $tenant->id));

            return;
        }

        tenancy()->initialize($tenant);

        try {
            foreach ($runs as $run) {
                $filePath = $this->tenantMigrationsPath.'/'.$run->migration_name.'.php';

                if (!file_exists($filePath)) {
                    $this->warn(sprintf('  [Tenant %s] Migration file not found for rollback: %s', $tenant->id, $run->migration_name));

                    continue;
                }

                try {
                    // require returns a migration object (anonymous class).
                    $migration = require $filePath;

                    if (method_exists($migration, 'down')) {
                        call_user_func([$migration, 'down']);
                    }

                    $run->fill([
                        'status' => TenantMigrationRun::STATUS_ROLLED_BACK,
                        'completed_at' => now(),
                    ])->save();

                    $this->line(sprintf('  [Tenant %s] Rolled back: %s', $tenant->id, $run->migration_name));

                } catch (Throwable $e) {
                    $this->hadFailures = true;
                    $safeMessage = $this->sanitizeErrorMessage($e->getMessage());
                    Log::error(sprintf('[erp:tenants-migrate] Rollback failed — Tenant %s — %s — %s', $tenant->id, $run->migration_name, $safeMessage));
                    $this->error(sprintf('  [Tenant %s] Rollback FAILED: %s', $tenant->id, $run->migration_name));
                }
            }
        } finally {
            tenancy()->end();
        }
    }

    /**
     * Strip potential PII patterns from error messages before logging.
     * (Belt-and-suspenders in addition to PiiScrubbingProcessor on the log channel.)
     */
    private function sanitizeErrorMessage(string $message): string
    {
        // Remove Indian mobile numbers.
        $message = preg_replace('/(?:\+91[\s\-]?|0)?[6-9]\d{9}/', '[MOBILE]', $message) ?? $message;
        // Remove email addresses.
        $message = preg_replace('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', '[EMAIL]', $message) ?? $message;

        return $message;
    }
}
