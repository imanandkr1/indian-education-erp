<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Central\PlatformAuditLog;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Support\Exceptions\ImmutableRecordException;
use App\Support\Security\HashChainCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tamper-Evident SHA-256 Audit Chain & Immutability Tests.
 *
 * Run: php artisan test --filter=AuditChainTamperTest
 */
function acProvisionTenant(array &$tenantIds, array &$dbs)
{
    $suffix = strtolower(Str::random(6));
    $dbName = 'erp_ac_'.$suffix;

    /** @var CreateTenantWithDatabaseAction $action */
    $action = app(CreateTenantWithDatabaseAction::class);
    $tenant = $action->execute([
        'name' => 'Audit Test School '.$suffix,
        'slug' => 'audit-'.$suffix,
        'domain' => "audit-{$suffix}.erp.test",
        'tenancy_db_name' => $dbName,
        'is_demo_sandbox' => true,
    ]);

    $tenantIds[] = $tenant->id;
    $dbs[] = $dbName;

    return $tenant;
}

function acCleanup(array $tenantIds, array $dbs): void
{
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    if ($tenantIds !== []) {
        DB::connection('central')->table('tenant_feature_flags')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('tenant_migration_runs')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('domains')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('tenants')->whereIn('id', $tenantIds)->delete();
    }

    if ($dbs !== []) {
        $host = (string) config('database.connections.central.host', '127.0.0.1');
        $port = (string) config('database.connections.central.port', '3306');
        $user = (string) config('database.connections.central.username', 'erp_local');
        $pass = (string) config('database.connections.central.password', '');
        $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        foreach ($dbs as $db) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
        }
    }
}

describe('SHA-256 Hash-Chained Audit Engine', function () {

    it('chains Tenant audit rows deterministically from GENESIS_HASH and blocks Eloquent update/delete', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = acProvisionTenant($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            /** @var AuditChainService $auditService */
            $auditService = app(AuditChainService::class);

            $row1 = $auditService->recordTenantAudit('role_assigned', ['role' => 'principal'], 1, 'school_admin');
            $row2 = $auditService->recordTenantAudit('settings_changed', ['locale' => 'hi'], 1, 'school_admin');
            $row3 = $auditService->recordTenantAudit('period_locked', ['period' => '2026-Q1'], 1, 'principal');

            expect($row1->previous_hash)->toBe(HashChainCalculator::GENESIS_HASH);
            expect($row2->previous_hash)->toBe($row1->row_hash);
            expect($row3->previous_hash)->toBe($row2->row_hash);

            tenancy()->end();

            $this->artisan('erp:audit-verify', ['--tenant' => $tenant->id])->assertExitCode(0);

            // Eloquent immutability enforcement
            tenancy()->initialize($tenant);
            expect(fn () => $row2->update(['event_type' => 'tampered']))->toThrow(ImmutableRecordException::class);
            expect(fn () => $row2->delete())->toThrow(ImmutableRecordException::class);
            tenancy()->end();
        } finally {
            acCleanup($tenantIds, $dbs);
        }
    });

    it('detects direct SQL payload tampering and row deletion via php artisan erp:audit-verify', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = acProvisionTenant($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            /** @var AuditChainService $auditService */
            $auditService = app(AuditChainService::class);

            $row1 = $auditService->recordTenantAudit('evt_one', ['step' => 1], 1);
            $row2 = $auditService->recordTenantAudit('evt_two', ['step' => 2], 1);
            $row3 = $auditService->recordTenantAudit('evt_three', ['step' => 3], 1);

            // Direct SQL payload modification on row #2 must fail verification
            DB::connection('tenant')->table('audit_logs')
                ->where('id', $row2->id)
                ->update(['payload_json' => json_encode(['step' => 999])]);

            tenancy()->end();

            $this->artisan('erp:audit-verify', ['--tenant' => $tenant->id])->assertExitCode(1);

            // Deleting row #2 leaves row #3 with broken previous_hash link
            tenancy()->initialize($tenant);
            DB::connection('tenant')->table('audit_logs')->where('id', $row2->id)->delete();
            expect(AuditLog::query()->count())->toBe(2);
            tenancy()->end();

            $this->artisan('erp:audit-verify', ['--tenant' => $tenant->id])->assertExitCode(1);
        } finally {
            acCleanup($tenantIds, $dbs);
        }
    });

    it('blocks update/delete on Central PlatformAuditLog and verifies central chain continuity', function () {
        /** @var AuditChainService $auditService */
        $auditService = app(AuditChainService::class);

        $beforeCount = PlatformAuditLog::on('central')->count();
        $row = $auditService->recordPlatformAudit('central_probe_event', ['probe' => true]);

        expect(fn () => $row->update(['event_type' => 'forged']))->toThrow(ImmutableRecordException::class);
        expect(fn () => $row->delete())->toThrow(ImmutableRecordException::class);

        $this->artisan('erp:audit-verify', ['--central' => true])->assertExitCode(0);

        // Clean up test row only via raw query so central DB stays tidy for later tests
        DB::connection('central')->table('platform_audit_logs')->where('id', '>', $beforeCount)->delete();
    });

});
