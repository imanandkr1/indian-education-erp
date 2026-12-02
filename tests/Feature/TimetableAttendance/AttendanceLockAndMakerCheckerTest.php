<?php

declare(strict_types=1);

use App\Modules\Academic\Actions\LockAcademicPeriodAction;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Exceptions\SelfApprovalException;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ApprovalService;
use App\Modules\IAM\Services\AuditVerificationService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Actions\RequestPostLockAttendanceEditAction;
use App\Modules\TimetableAttendance\Events\StudentMarkedAbsent;
use App\Modules\TimetableAttendance\Exceptions\AttendanceSessionLockedException;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 8 Daily/Period Attendance Marking, Academic Lock Enforcement,
 * Server-Wins Finalization & Maker-Checker Post-Lock Override Tests.
 *
 * Run: php artisan test --filter=AttendanceLockAndMakerCheckerTest
 */
describe('Attendance Marking, Period Locks & Post-Lock Maker-Checker', function () {

    it('marks daily/period attendance cleanly, enforces period locks and Server-Wins finalization, and applies Maker-Checker overrides with audit trail', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_s8att_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Attendance School '.$suffix,
                'slug' => 'att-'.$suffix,
                'domain' => "att-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();

            $admin = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Admin', 'email' => 'admin@att.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $admin->assignRole('school_admin');

            $teacher = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Class Teacher', 'email' => 'teacher@att.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $teacher->assignRole('class_teacher');

            $principal = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Principal Checker', 'email' => 'prin@att.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $principal->assignRole('principal');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $unit = app(AcademicUnitService::class)->create(['code' => 'CLS-8', 'name' => 'Class 8', 'unit_type' => 'class', 'display_order' => 8]);
            $secA = app(SectionService::class)->save(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit->id, 'name' => 'A']);
            $secB = app(SectionService::class)->save(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit->id, 'name' => 'B']);
            $math = Subject::query()->create(['code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'core', 'is_active' => true]);

            $staff = app(StaffDirectoryService::class)->save(['primary_campus_id' => $campus->id, 'user_id' => $teacher->id, 'staff_code' => 'STF-T1', 'full_name' => 'Teacher One', 'designation' => 'TGT', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);
            $slotMonP1 = app(TimetableService::class)->saveSlot([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'section_id' => $secA->id,
                'subject_id' => $math->id,
                'staff_member_id' => $staff->id,
                'day_of_week' => 1, // Monday
                'period_number' => 1,
            ]);

            $admit = app(AdmitStudentAction::class);
            $s1 = $admit->execute(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit->id, 'section_id' => $secA->id, 'full_name' => 'Student One', 'date_of_birth' => '2013-05-01', 'gender' => 'male', 'roll_number' => '08A01', 'guardian_name' => 'G1', 'guardian_phone' => '9811001101'], $admin->id);
            $s2 = $admit->execute(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit->id, 'section_id' => $secA->id, 'full_name' => 'Student Two', 'date_of_birth' => '2013-06-01', 'gender' => 'female', 'roll_number' => '08A02', 'guardian_name' => 'G2', 'guardian_phone' => '9811001102'], $admin->id);
            $enr1 = $s1->enrollments()->firstOrFail();
            $enr2 = $s2->enrollments()->firstOrFail();

            Event::fake([StudentMarkedAbsent::class]);

            /** @var MarkAttendanceAction $markAction */
            $markAction = app(MarkAttendanceAction::class);

            // 1. Mark Daily register cleanly (Mon 2026-08-10)
            $dailySession = $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'daily',
                timetableSlotId: null,
                records: [
                    ['student_enrollment_id' => $enr1->id, 'status' => 'present'],
                    ['student_enrollment_id' => $enr2->id, 'status' => 'absent', 'remarks' => 'Sick'],
                ],
                actorUserId: $teacher->id,
                actorRole: 'class_teacher',
                finalizeImmediately: false,
            );

            Event::assertDispatched(StudentMarkedAbsent::class);
            expect($dailySession->is_finalized)->toBeFalse();

            // Repeating unfinalized daily mark updates cleanly without creating duplicate NULL slot row (`slot_scope_id = 0`)
            $dailyUpdated = $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'daily',
                timetableSlotId: null,
                records: [
                    ['student_enrollment_id' => $enr1->id, 'status' => 'present'],
                    ['student_enrollment_id' => $enr2->id, 'status' => 'late', 'remarks' => 'Arrived 08:25'],
                ],
                actorUserId: $teacher->id,
            );
            expect($dailyUpdated->id)->toBe($dailySession->id);
            expect(AttendanceSession::query()->where('section_id', $secA->id)->where('attendance_mode', 'daily')->count())->toBe(1);

            // 2. Period-wise mark validated against slot dayOfWeekIso (2026-08-11 Tue blocked for Mon slot)
            expect(fn () => $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-11',
                attendanceMode: 'period',
                timetableSlotId: $slotMonP1->id,
                records: [['student_enrollment_id' => $enr1->id, 'status' => 'present']],
                actorUserId: $teacher->id,
            ))->toThrow(InvalidArgumentException::class);

            // Wrong section for slot also blocked
            expect(fn () => $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secB->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'period',
                timetableSlotId: $slotMonP1->id,
                records: [],
                actorUserId: $teacher->id,
            ))->toThrow(InvalidArgumentException::class);

            // Valid period register
            $periodSession = $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'period',
                timetableSlotId: $slotMonP1->id,
                records: [
                    ['student_enrollment_id' => $enr1->id, 'status' => 'present'],
                    ['student_enrollment_id' => $enr2->id, 'status' => 'present'],
                ],
                actorUserId: $teacher->id,
            );
            expect($periodSession->attendance_mode)->toBe('period');

            // 3. Finalize daily session -> Server-Wins blocks direct edit
            $finalized = $markAction->finalizeSession($dailySession, $teacher->id, 'class_teacher');
            expect($finalized->is_finalized)->toBeTrue();

            expect(fn () => $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'daily',
                timetableSlotId: null,
                records: [['student_enrollment_id' => $enr2->id, 'status' => 'present']],
                actorUserId: $admin->id,
            ))->toThrow(AttendanceSessionLockedException::class);

            // 4. Maker-Checker Post-Lock Attendance Correction
            /** @var RequestPostLockAttendanceEditAction $editAction */
            $editAction = app(RequestPostLockAttendanceEditAction::class);
            $approvalId = $editAction->execute(
                attendanceSession: $finalized,
                studentEnrollmentId: $enr2->id,
                proposedStatus: 'excused',
                makerReason: 'Medical certificate submitted later in afternoon',
                makerUserId: $teacher->id,
                remarks: 'Verified medical note',
            );

            $approvalReq = ApprovalRequest::query()->findOrFail($approvalId);
            /** @var ApprovalService $approvalService */
            $approvalService = app(ApprovalService::class);

            // Maker cannot self-approve
            expect(fn () => $approvalService->approve($approvalReq, $teacher, 'Self attempt'))
                ->toThrow(SelfApprovalException::class);

            // Distinct Principal approves -> atomically updates AttendanceRecord & writes AuditLog
            $approvalService->approve($approvalReq, $principal, 'Approved medical excuse');

            $updatedRec = AttendanceRecord::query()
                ->where('attendance_session_id', $finalized->id)
                ->where('student_enrollment_id', $enr2->id)
                ->firstOrFail();
            expect($updatedRec->status)->toBe('excused');
            expect($updatedRec->remarks)->toBe('Verified medical note');
            expect(AuditLog::query()->where('event_type', 'attendance_post_lock_override_applied')->count())->toBe(1);

            // 5. AcademicPeriodLock (`attendance`) blocks new marking & staff attendance
            $lock = app(LockAcademicPeriodAction::class)->execute(
                sessionId: $session->id,
                lockScope: AcademicPeriodLock::SCOPE_ATTENDANCE,
                actorUserId: $principal->id,
                actorRole: 'principal',
                campusId: $campus->id,
            );
            expect($lock->is_active)->toBeTrue();

            expect(fn () => $markAction->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secA->id,
                attendanceDate: '2026-08-12',
                attendanceMode: 'daily',
                timetableSlotId: null,
                records: [['student_enrollment_id' => $enr1->id, 'status' => 'present']],
                actorUserId: $teacher->id,
            ))->toThrow(PeriodLockedException::class);

            expect(fn () => $markAction->markStaffAttendance(
                campusId: $campus->id,
                staffMemberId: $staff->id,
                attendanceDate: '2026-08-12',
                status: 'present',
                remarks: null,
                actorUserId: $principal->id,
            ))->toThrow(PeriodLockedException::class);

            expect(app(AcademicLockService::class)->isLocked($session->id, AcademicPeriodLock::SCOPE_ATTENDANCE, $campus->id))->toBeTrue();

            // Audit integrity verification
            $verify = app(AuditVerificationService::class)->verifyActiveTenant();
            expect($verify['valid'])->toBeTrue();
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
