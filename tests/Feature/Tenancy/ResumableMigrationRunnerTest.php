<?php

declare(strict_types=1);

use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Central\TenantMigrationRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * ResumableMigrationRunner & Multi-Tenancy Foundation Feature Tests
 *
 * End-to-end verification of `php artisan erp:tenants-migrate` across real
 * provisioned MySQL tenant databases (Tenant A, Tenant B, Tenant C):
 *  - Failure isolation when Tenant B triggers a real MySQL DDL failure
 *  - Tenant A and Tenant C complete normally and persist their schema changes
 *  - `tenant_migration_runs` records per-tenant checkpoints + sanitized errors
 *  - `--resume` skips already-completed tenants and repairs Tenant B cleanly
 *  - `--rollback` runs `down()` cleanly and sets status to `rolled_back`
 *  - MySQL advisory lock (`GET_LOCK`) blocks concurrent runs on the same tenant
 *  - `DatabaseTenancyBootstrapper` & `FilesystemTenancyBootstrapper` (`tenants/{id}/`)
 *
 * @group migration-runner
 *
 * Run: php artisan test --filter=ResumableMigrationRunnerTest
 */

// ---------------------------------------------------------------------------
// Helpers (raw PDO for ephemeral test DB lifecycle — never touches erp_central)
// ---------------------------------------------------------------------------

function makeTestMySqlPdo(): PDO
{
    $host = (string) config('database.connections.central.host', '127.0.0.1');
    $port = (string) config('database.connections.central.port', '3306');
    $user = (string) config('database.connections.central.username', 'erp_local');
    $pass = (string) config('database.connections.central.password', '');

    return new PDO(
        "mysql:host={$host};port={$port};charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

/**
 * Provision an ephemeral Tenant record and its real MySQL database without firing
 * automatic TenantCreated migration jobs.
 *
 * @param  list<string>  $createdDbs
 * @param  list<string>  $createdTenantIds
 */
function provisionEphemeralTenant(string $suffix, array &$createdDbs, array &$createdTenantIds): Tenant
{
    $id = (string) Str::uuid();
    $dbName = 'erp_stage4_test_'.$suffix.'_'.strtolower(Str::random(6));

    $pdo = makeTestMySqlPdo();
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $createdDbs[] = $dbName;

    DB::connection('central')->table('tenants')->insert([
        'id' => $id,
        'organisation_id' => null,
        'slug' => 'stage4-'.$suffix.'-'.strtolower(Str::random(6)),
        'name' => 'Stage4 Test School '.strtoupper($suffix),
        'tenancy_db_name' => $dbName,
        'tenancy_mode' => 'saas',
        'status' => 'active',
        'is_demo_sandbox' => 1,
        'data' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $createdTenantIds[] = $id;

    /** @var Tenant */
    return Tenant::on('central')->findOrFail($id);
}

/**
 * Tear down ephemeral databases, tenant rows, and temp migration directories.
 *
 * @param  list<string>  $createdDbs
 * @param  list<string>  $createdTenantIds
 * @param  list<string>  $tempDirs
 */
function cleanupEphemeralResources(array $createdDbs, array $createdTenantIds, array $tempDirs): void
{
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    if ($createdTenantIds !== []) {
        DB::connection('central')->table('tenant_migration_runs')
            ->whereIn('tenant_id', $createdTenantIds)
            ->delete();
        DB::connection('central')->table('tenants')
            ->whereIn('id', $createdTenantIds)
            ->delete();
    }

    if ($createdDbs !== []) {
        $pdo = makeTestMySqlPdo();
        foreach ($createdDbs as $dbName) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        }
    }

    foreach ($tempDirs as $dir) {
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }
    }
}

function makeTempTenantMigrationDir(string $migrationFilename, string $tableName): string
{
    $dir = storage_path('framework/testing/tenant_migrations_'.Str::random(8));
    File::ensureDirectoryExists($dir);

    $code = <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$tableName}', function (Blueprint \$table) {
            \$table->id();
            \$table->string('label', 64);
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$tableName}');
    }
};
PHP;

    file_put_contents($dir.'/'.$migrationFilename.'.php', $code);

    return $dir;
}

// ---------------------------------------------------------------------------
// Tests
// ---------------------------------------------------------------------------

describe('erp:tenants-migrate — 3-tenant failure isolation, --resume & --rollback', function () {

    it('isolates Tenant B DDL failure while completing Tenants A & C, resumes cleanly, and rolls back down()', function () {
        $createdDbs = [];
        $createdTenantIds = [];
        $tempDirs = [];

        try {
            $tenantA = provisionEphemeralTenant('a', $createdDbs, $createdTenantIds);
            $tenantB = provisionEphemeralTenant('b', $createdDbs, $createdTenantIds);
            $tenantC = provisionEphemeralTenant('c', $createdDbs, $createdTenantIds);

            $migrationName = '2026_11_30_900001_create_stage4_probe_items_table';
            $tmpDir = makeTempTenantMigrationDir($migrationName, 'stage4_probe_items');
            $tempDirs[] = $tmpDir;

            // Sabotage Tenant B ONLY by pre-creating the target table so `CREATE TABLE` fails via real MySQL DDL error.
            $pdo = makeTestMySqlPdo();
            $pdo->exec("CREATE TABLE `{$tenantB->tenancy_db_name}`.`stage4_probe_items` (`id` BIGINT UNSIGNED PRIMARY KEY)");

            // 1. Run batch across all 3 tenants — expect exit code 1 (Tenant B failed), while A & C complete.
            $tenantIdList = implode(',', [$tenantA->id, $tenantB->id, $tenantC->id]);

            $this->artisan('erp:tenants-migrate', [
                '--path' => $tmpDir,
                '--tenants' => $tenantIdList,
            ])->assertExitCode(1);

            $runA = TenantMigrationRun::on('central')
                ->where('tenant_id', $tenantA->id)
                ->where('migration_name', $migrationName)
                ->first();
            $runB = TenantMigrationRun::on('central')
                ->where('tenant_id', $tenantB->id)
                ->where('migration_name', $migrationName)
                ->first();
            $runC = TenantMigrationRun::on('central')
                ->where('tenant_id', $tenantC->id)
                ->where('migration_name', $migrationName)
                ->first();

            expect($runA?->status)->toBe(TenantMigrationRun::STATUS_COMPLETED);
            expect($runB?->status)->toBe(TenantMigrationRun::STATUS_FAILED);
            expect((string) $runB?->error_message)->toContain('stage4_probe_items');
            expect($runC?->status)->toBe(TenantMigrationRun::STATUS_COMPLETED);

            // Confirm tables actually exist in Tenant A and Tenant C DBs.
            $tablesA = $pdo->query("SHOW TABLES FROM `{$tenantA->tenancy_db_name}` LIKE 'stage4_probe_items'")->fetchAll();
            $tablesC = $pdo->query("SHOW TABLES FROM `{$tenantC->tenancy_db_name}` LIKE 'stage4_probe_items'")->fetchAll();
            expect($tablesA)->toHaveCount(1);
            expect($tablesC)->toHaveCount(1);

            // 2. Fix Tenant B's conflicting table and run with --resume.
            $pdo->exec("DROP TABLE `{$tenantB->tenancy_db_name}`.`stage4_probe_items`");

            $this->artisan('erp:tenants-migrate', [
                '--path' => $tmpDir,
                '--tenants' => $tenantIdList,
                '--resume' => true,
            ])->assertExitCode(0);

            // Tenant A & C must have been skipped (still only 1 run row each).
            expect(TenantMigrationRun::on('central')->where('tenant_id', $tenantA->id)->count())->toBe(1);
            expect(TenantMigrationRun::on('central')->where('tenant_id', $tenantC->id)->count())->toBe(1);

            // Tenant B now has a completed run and the real migrated table.
            $completedB = TenantMigrationRun::on('central')
                ->where('tenant_id', $tenantB->id)
                ->where('status', TenantMigrationRun::STATUS_COMPLETED)
                ->exists();
            expect($completedB)->toBeTrue();

            $tablesB = $pdo->query("SHOW TABLES FROM `{$tenantB->tenancy_db_name}` LIKE 'stage4_probe_items'")->fetchAll();
            expect($tablesB)->toHaveCount(1);

            // 3. Test --rollback runs down() on Tenant A without touching Tenant C.
            $this->artisan('erp:tenants-migrate', [
                '--path' => $tmpDir,
                '--tenants' => $tenantA->id,
                '--rollback' => true,
            ])->assertExitCode(0);

            $tablesAAfterRollback = $pdo->query("SHOW TABLES FROM `{$tenantA->tenancy_db_name}` LIKE 'stage4_probe_items'")->fetchAll();
            $tablesCAfterRollback = $pdo->query("SHOW TABLES FROM `{$tenantC->tenancy_db_name}` LIKE 'stage4_probe_items'")->fetchAll();
            expect($tablesAAfterRollback)->toHaveCount(0);
            expect($tablesCAfterRollback)->toHaveCount(1);

            $runAAfterRollback = TenantMigrationRun::on('central')->find($runA->id);
            expect($runAAfterRollback?->status)->toBe(TenantMigrationRun::STATUS_ROLLED_BACK);
        } finally {
            cleanupEphemeralResources($createdDbs, $createdTenantIds, $tempDirs);
        }
    });

    it('respects MySQL advisory lock and skips locked tenant during concurrent invocation', function () {
        $createdDbs = [];
        $createdTenantIds = [];
        $tempDirs = [];
        $secondPdo = null;
        $lockName = '';

        try {
            $tenant = provisionEphemeralTenant('lock', $createdDbs, $createdTenantIds);
            $migrationName = '2026_11_30_900002_create_locked_table';
            $tmpDir = makeTempTenantMigrationDir($migrationName, 'stage4_locked_table');
            $tempDirs[] = $tmpDir;

            $lockName = 'erp_migrate_tenant_'.$tenant->id;

            // Hold GET_LOCK on an independent MySQL connection to simulate another deploy pod.
            $secondPdo = makeTestMySqlPdo();
            $stmt = $secondPdo->prepare('SELECT GET_LOCK(?, 1) AS acquired');
            $stmt->execute([$lockName]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            expect((int) ($row['acquired'] ?? 0))->toBe(1);

            // Running erp:tenants-migrate must time out acquiring lock cleanly without running the migration.
            $this->artisan('erp:tenants-migrate', [
                '--path' => $tmpDir,
                '--tenants' => $tenant->id,
                '--lock-timeout' => 1,
            ])->assertExitCode(0);

            expect(
                TenantMigrationRun::on('central')->where('tenant_id', $tenant->id)->count()
            )->toBe(0);
        } finally {
            if ($secondPdo instanceof PDO && $lockName !== '') {
                $rel = $secondPdo->prepare('SELECT RELEASE_LOCK(?)');
                $rel->execute([$lockName]);
            }

            cleanupEphemeralResources($createdDbs, $createdTenantIds, $tempDirs);
        }
    });

});

describe('stancl/tenancy — DB switching & tenant_s3 isolation bootstrappers', function () {

    it('switches MySQL database and isolates tenant_s3 root path on initialize() and reverts on end()', function () {
        $createdDbs = [];
        $createdTenantIds = [];

        try {
            $tenantA = provisionEphemeralTenant('isoa', $createdDbs, $createdTenantIds);

            $centralDb = DB::connection()->getDatabaseName();
            expect($centralDb)->toBe((string) config('database.connections.central.database'));

            tenancy()->initialize($tenantA);

            expect(DB::connection()->getDatabaseName())->toBe($tenantA->tenancy_db_name);
            expect(config('filesystems.disks.tenant_s3.root'))->toBe('tenants/'.$tenantA->id.'/');

            tenancy()->end();

            expect(DB::connection()->getDatabaseName())->toBe($centralDb);
            expect(config('filesystems.disks.tenant_s3.root'))->toBeNull();
        } finally {
            cleanupEphemeralResources($createdDbs, $createdTenantIds, []);
        }
    });

});
