<?php

declare(strict_types=1);

use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Models\Tenant\Student;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Stage 7 Cross-Tenant Isolation (`student_id = 1`, Guardian API Bearer Tokens)
 * and Full Tenant Migration Rollback (`up -> down -> up` including deferred FKs) Tests.
 *
 * Run: php artisan test --filter=Stage7CrossTenantIsolationAndRollbackTest
 */
describe('Stage 7 Cross-Tenant Isolation & Migration Rollback', function () {

    it('isolates Staff, Students, Guardians & Sanctuary API tokens across Tenant A & B, and supports full Stage 7 migration rollback/re-apply', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);

            $domainA = "s7a-{$suffix}.erp.test";
            $dbA = 'erp_s7a_'.$suffix;
            $tenantA = $provisioner->execute([
                'name' => 'Stage 7 Alpha '.$suffix,
                'slug' => 's7a-'.$suffix,
                'domain' => $domainA,
                'tenancy_db_name' => $dbA,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantA->id;
            $dbs[] = $dbA;

            $domainB = "s7b-{$suffix}.erp.test";
            $dbB = 'erp_s7b_'.$suffix;
            $tenantB = $provisioner->execute([
                'name' => 'Stage 7 Beta '.$suffix,
                'slug' => 's7b-'.$suffix,
                'domain' => $domainB,
                'tenancy_db_name' => $dbB,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantB->id;
            $dbs[] = $dbB;

            // Populate Tenant A (`student_id = 1`, `guardian_user`)
            tenancy()->initialize($tenantA);
            $campusA = Campus::query()->where('is_primary', true)->firstOrFail();
            $adminA = User::query()->create(['default_campus_id' => $campusA->id, 'name' => 'Admin A', 'email' => 'aa@s7a.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $adminA->assignRole('school_admin');
            $guardianA = User::query()->create(['default_campus_id' => $campusA->id, 'name' => 'Guardian A', 'email' => 'ga@s7a.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $guardianA->assignRole('guardian');

            $sessionA = app(AcademicSessionService::class)->createSession(['session_code' => '2026-27', 'name' => 'A 26', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true]);
            $unitA = app(AcademicUnitService::class)->create(['code' => 'CLS-1', 'name' => 'Class 1', 'unit_type' => 'class', 'display_order' => 1]);
            $secA = app(SectionService::class)->save(['campus_id' => $campusA->id, 'academic_session_id' => $sessionA->id, 'academic_unit_id' => $unitA->id, 'name' => 'A']);

            app(StaffDirectoryService::class)->save(['primary_campus_id' => $campusA->id, 'staff_code' => 'STF-A1', 'full_name' => 'Alpha Staff', 'designation' => 'Teacher', 'staff_category' => 'teaching', 'joining_on' => '2025-04-01', 'status' => 'active']);
            $stuA = app(AdmitStudentAction::class)->execute([
                'campus_id' => $campusA->id, 'academic_session_id' => $sessionA->id, 'academic_unit_id' => $unitA->id, 'section_id' => $secA->id,
                'full_name' => 'Alpha Child', 'date_of_birth' => '2019-01-01', 'gender' => 'male',
                'guardian_user_id' => $guardianA->id, 'guardian_name' => 'Guardian A', 'guardian_phone' => '9811111111',
            ], (int) $adminA->id);
            $tokenA = $guardianA->createToken('ga-token')->plainTextToken;
            tenancy()->end();

            // Populate Tenant B (`student_id = 1`, separate data)
            tenancy()->initialize($tenantB);
            $campusB = Campus::query()->where('is_primary', true)->firstOrFail();
            $adminB = User::query()->create(['default_campus_id' => $campusB->id, 'name' => 'Admin B', 'email' => 'ab@s7b.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $adminB->assignRole('school_admin');
            $sessionB = app(AcademicSessionService::class)->createSession(['session_code' => '2026-27', 'name' => 'B 26', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true]);
            $unitB = app(AcademicUnitService::class)->create(['code' => 'CLS-1', 'name' => 'Class 1', 'unit_type' => 'class', 'display_order' => 1]);
            $secB = app(SectionService::class)->save(['campus_id' => $campusB->id, 'academic_session_id' => $sessionB->id, 'academic_unit_id' => $unitB->id, 'name' => 'A']);

            $stuB = app(AdmitStudentAction::class)->execute([
                'campus_id' => $campusB->id, 'academic_session_id' => $sessionB->id, 'academic_unit_id' => $unitB->id, 'section_id' => $secB->id,
                'full_name' => 'Beta Child', 'date_of_birth' => '2019-02-02', 'gender' => 'female',
                'guardian_name' => 'Guardian B', 'guardian_phone' => '9822222222',
            ], (int) $adminB->id);

            expect($stuB->id)->toBe($stuA->id); // Sequential id=1 in isolated DBs
            expect(StaffMember::query()->where('staff_code', 'STF-A1')->exists())->toBeFalse();
            expect(Student::query()->where('full_name', 'Alpha Child')->exists())->toBeFalse();
            tenancy()->end();

            // Tenant A Bearer token fails with 401 on Tenant B's Guardian API
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainB}/api/v1/guardian/children")
                ->assertStatus(401);

            app('auth')->forgetGuards();
            $okRes = $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainA}/api/v1/guardian/children");
            $okRes->assertStatus(200);
            expect(collect($okRes->json('data.children'))->pluck('full_name')->all())
                ->toContain('Alpha Child')
                ->not->toContain('Beta Child');

            // Rollback down -> up including deferred Stage 7 FKs on Tenant B
            $rollbackExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
                '--rollback' => true,
            ]);
            expect($rollbackExit)->toBe(0);

            tenancy()->initialize($tenantB);
            expect(Schema::connection('tenant')->hasTable('students'))->toBeFalse();
            expect(Schema::connection('tenant')->hasTable('staff_members'))->toBeFalse();
            expect(Schema::connection('tenant')->hasTable('certificate_issues'))->toBeFalse();
            expect(Schema::connection('tenant')->hasTable('parental_consents'))->toBeFalse();
            tenancy()->end();

            $reapplyExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
            ]);
            expect($reapplyExit)->toBe(0);

            tenancy()->initialize($tenantB);
            expect(Schema::connection('tenant')->hasTable('students'))->toBeTrue();
            expect(Schema::connection('tenant')->hasTable('staff_members'))->toBeTrue();
            expect(Schema::connection('tenant')->hasTable('guardian_student'))->toBeTrue();
            expect(Schema::connection('tenant')->hasTable('subject_enrollments'))->toBeTrue();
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
