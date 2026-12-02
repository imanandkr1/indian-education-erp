<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Stage 8 Cross-Tenant Isolation (`timetable_slots`, `attendance_sessions`, Sanctum Bearer API)
 * and Full Stage 8 Tenant Migration Rollback (`up -> down -> up`) Tests.
 *
 * Run: php artisan test --filter=Stage8CrossTenantIsolationAndRollbackTest
 */
describe('Stage 8 Cross-Tenant Isolation & Migration Rollback', function () {

    it('isolates Timetable/Attendance data & Sanctum tokens across Tenant A & B, and supports clean Stage 8 migration rollback/re-apply', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);

            $domainA = "s8a-{$suffix}.erp.test";
            $dbA = 'erp_s8a_'.$suffix;
            $tenantA = $provisioner->execute([
                'name' => 'Stage 8 Alpha '.$suffix,
                'slug' => 's8a-'.$suffix,
                'domain' => $domainA,
                'tenancy_db_name' => $dbA,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantA->id;
            $dbs[] = $dbA;

            $domainB = "s8b-{$suffix}.erp.test";
            $dbB = 'erp_s8b_'.$suffix;
            $tenantB = $provisioner->execute([
                'name' => 'Stage 8 Beta '.$suffix,
                'slug' => 's8b-'.$suffix,
                'domain' => $domainB,
                'tenancy_db_name' => $dbB,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenantB->id;
            $dbs[] = $dbB;

            // Populate Tenant A (`timetable_slot = 1`, `attendance_session = 1`)
            tenancy()->initialize($tenantA);
            $campusA = Campus::query()->where('is_primary', true)->firstOrFail();
            $adminA = User::query()->create(['default_campus_id' => $campusA->id, 'name' => 'Admin A', 'email' => 'aa@s8a.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $adminA->assignRole('school_admin');
            $teacherA = User::query()->create(['default_campus_id' => $campusA->id, 'name' => 'Teacher A', 'email' => 'ta@s8a.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $teacherA->assignRole('class_teacher');

            $sessionA = app(AcademicSessionService::class)->createSession(['session_code' => '2026-27', 'name' => 'A 26', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'is_current' => true]);
            $unitA = app(AcademicUnitService::class)->create(['code' => 'CLS-1', 'name' => 'Class 1', 'unit_type' => 'class', 'display_order' => 1]);
            $secA = app(SectionService::class)->save(['campus_id' => $campusA->id, 'academic_session_id' => $sessionA->id, 'academic_unit_id' => $unitA->id, 'name' => 'A']);
            $mathA = Subject::query()->create(['code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'core', 'is_active' => true]);
            $staffA = app(StaffDirectoryService::class)->save(['primary_campus_id' => $campusA->id, 'user_id' => $teacherA->id, 'staff_code' => 'STF-A1', 'full_name' => 'Alpha Teacher', 'designation' => 'PRT', 'staff_category' => 'teaching', 'joining_on' => '2025-04-01', 'status' => 'active']);
            app(StaffAllocationService::class)->assignSubjectAndOptionalClassTeacher($campusA->id, $sessionA->id, $staffA->id, $secA->id, $mathA->id, true, $adminA->id);

            $slotA = app(TimetableService::class)->saveSlot(['campus_id' => $campusA->id, 'academic_session_id' => $sessionA->id, 'section_id' => $secA->id, 'subject_id' => $mathA->id, 'staff_member_id' => $staffA->id, 'day_of_week' => 1, 'period_number' => 1]);
            $stuA = app(AdmitStudentAction::class)->execute([
                'campus_id' => $campusA->id, 'academic_session_id' => $sessionA->id, 'academic_unit_id' => $unitA->id, 'section_id' => $secA->id,
                'full_name' => 'Alpha Attendance Kid', 'date_of_birth' => '2019-01-01', 'gender' => 'male',
                'guardian_name' => 'Guardian A', 'guardian_phone' => '9811111111',
            ], (int) $adminA->id);
            $attA = app(MarkAttendanceAction::class)->markStudentRegister(
                $campusA->id,
                $secA->id,
                '2026-08-10',
                'daily',
                null,
                [['student_enrollment_id' => $stuA->enrollments()->firstOrFail()->id, 'status' => 'present']],
                $teacherA->id,
            );
            $tokenA = $teacherA->createToken('ta-token')->plainTextToken;
            tenancy()->end();

            // Tenant B has zero Stage 8 rows initially & separate ID space
            tenancy()->initialize($tenantB);
            expect(TimetableSlot::query()->find($slotA->id))->toBeNull();
            expect(AttendanceSession::query()->find($attA->id))->toBeNull();
            tenancy()->end();

            // Tenant A Bearer token returns 401 on Tenant B API routes, 200 on Tenant A
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainB}/api/v1/attendance/offline-roster")
                ->assertStatus(401);

            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainB}/api/v1/timetable/my-schedule")
                ->assertStatus(401);

            app('auth')->forgetGuards();
            $okRes = $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$domainA}/api/v1/attendance/offline-roster?campus_id={$campusA->id}&date=2026-08-10");
            $okRes->assertStatus(200);
            expect($okRes->json('data.sections.0.students.0.full_name'))->toBe('Alpha Attendance Kid');

            // Rollback down -> up on Tenant B verifies all 7 Stage 8 tables + dependent stages drop & re-apply cleanly
            $rollbackExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
                '--rollback' => true,
            ]);
            expect($rollbackExit)->toBe(0);

            tenancy()->initialize($tenantB);
            foreach ([
                'timetable_slots',
                'staff_leave_requests',
                'staff_attendance_records',
                'substitution_assignments',
                'attendance_sessions',
                'attendance_records',
                'offline_sync_batches',
            ] as $table) {
                expect(Schema::connection('tenant')->hasTable($table))->toBeFalse();
            }
            tenancy()->end();

            $reapplyExit = Artisan::call('erp:tenants-migrate', [
                '--tenants' => $tenantB->id,
            ]);
            expect($reapplyExit)->toBe(0);

            tenancy()->initialize($tenantB);
            foreach ([
                'timetable_slots',
                'staff_leave_requests',
                'staff_attendance_records',
                'substitution_assignments',
                'attendance_sessions',
                'attendance_records',
                'offline_sync_batches',
            ] as $table) {
                expect(Schema::connection('tenant')->hasTable($table))->toBeTrue();
            }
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

                foreach ($dbs as $db) {
                    $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
                }
            }
        }
    });
});
