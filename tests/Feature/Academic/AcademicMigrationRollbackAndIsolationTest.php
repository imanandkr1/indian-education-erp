<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Stage 6 Migration Rollback (`up -> down -> up`) & Cross-Tenant Academic Isolation Tests.
 *
 * Run: php artisan test --filter=AcademicMigrationRollbackAndIsolationTest
 */
describe('Academic Migration Rollback & Cross-Tenant Isolation', function () {

    it('isolates Academic records and Calendar API tokens cleanly across Tenant A and Tenant B, and supports full migration rollback/re-apply', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);

            $domainA = "aca-{$suffix}.erp.test";
            $dbA = 'erp_aca_'.$suffix;
            $tenantA = $provisioner->execute([
                'name' => 'Academic Alpha '.$suffix,
                'slug' => 'aca-'.$suffix,
                'domain' => $domainA,
                'tenancy_db_name' => $dbA,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantA->id;
            $dbs[] = $dbA;

            $domainB = "acb-{$suffix}.erp.test";
            $dbB = 'erp_acb_'.$suffix;
            $tenantB = $provisioner->execute([
                'name' => 'Academic Beta '.$suffix,
                'slug' => 'acb-'.$suffix,
                'domain' => $domainB,
                'tenancy_db_name' => $dbB,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantB->id;
            $dbs[] = $dbB;

            // Populate Tenant A with Board id=1 & Calendar Event
            tenancy()->initialize($tenantA);
            $boardA = Board::query()->create(['code' => 'CBSE-A', 'name' => 'Alpha CBSE', 'board_type' => 'cbse']);
            $sessionA = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => 'Alpha Session',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            app(AcademicCalendarService::class)->saveEvent([
                'academic_session_id' => $sessionA->id,
                'title' => 'Alpha Secret Exam',
                'event_type' => 'exam_window',
                'starts_on' => '2026-09-10',
                'ends_on' => '2026-09-20',
            ]);
            $userA = User::query()->create([
                'name' => 'Alpha Teacher',
                'email' => 'alpha@aca.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $userA->assignRole('class_teacher');
            $tokenA = $userA->createToken('pwa')->plainTextToken;
            tenancy()->end();

            // Populate Tenant B with Board id=1 & separate Calendar Event
            tenancy()->initialize($tenantB);
            $boardB = Board::query()->create(['code' => 'ICSE-B', 'name' => 'Beta ICSE', 'board_type' => 'icse']);
            $sessionB = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => 'Beta Session',
                'starts_on' => '2026-06-01',
                'ends_on' => '2027-05-31',
                'is_current' => true,
            ]);
            app(AcademicCalendarService::class)->saveEvent([
                'academic_session_id' => $sessionB->id,
                'title' => 'Beta Founders Day',
                'event_type' => 'event',
                'starts_on' => '2026-11-15',
                'ends_on' => '2026-11-15',
            ]);
            expect($boardB->id)->toBe($boardA->id); // Same sequential ID 1 in distinct isolated DB
            expect(Board::query()->where('code', 'CBSE-A')->exists())->toBeFalse();
            tenancy()->end();

            // Cross-tenant API token test: Tenant A Bearer token fails with 401 on Tenant B's domain
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainB}/api/v1/calendar/events")
                ->assertStatus(401);

            app('auth')->forgetGuards();
            $okRes = $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainA}/api/v1/calendar/events");
            $okRes->assertStatus(200);
            expect(collect($okRes->json('data.events'))->pluck('title')->all())
                ->toContain('Alpha Secret Exam')
                ->not->toContain('Beta Founders Day');

            // Rollback test (`up -> down -> up`) on Tenant B via Resumable Migration Runner
            $rollbackExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
                '--rollback' => true,
            ]);
            expect($rollbackExit)->toBe(0);

            tenancy()->initialize($tenantB);
            expect(Schema::connection('tenant')->hasTable('boards'))->toBeFalse();
            expect(Schema::connection('tenant')->hasTable('academic_period_locks'))->toBeFalse();
            expect(Schema::connection('tenant')->hasTable('campuses'))->toBeFalse();
            tenancy()->end();

            $reapplyExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
            ]);
            expect($reapplyExit)->toBe(0);

            tenancy()->initialize($tenantB);
            expect(Schema::connection('tenant')->hasTable('boards'))->toBeTrue();
            expect(Schema::connection('tenant')->hasTable('academic_period_locks'))->toBeTrue();
            tenancy()->end();
        } finally {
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

                foreach ($dbs as $dbName) {
                    $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
                }
            }
        }
    });
});
