<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\AuditVerificationService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use App\Modules\Platform\Services\TenantSettingService;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\TimetableAttendance\Actions\AssignSubstituteAction;
use App\Modules\TimetableAttendance\Actions\DecideStaffLeaveAction;
use App\Modules\TimetableAttendance\Actions\SubmitStaffLeaveAction;
use App\Modules\TimetableAttendance\Events\StaffLeaveApproved;
use App\Modules\TimetableAttendance\Events\SubstitutionAssigned;
use App\Modules\TimetableAttendance\Exceptions\SubstitutionConflictException;
use App\Modules\TimetableAttendance\Exceptions\TimetableConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Services\SubstituteAllocatorService;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 8 Timetable Clash Detection, Configurable Substitute Allocator, Leave & DB CHECK Tests.
 *
 * Run: php artisan test --filter=TimetableClashAndSubstituteAllocatorTest
 */
describe('Timetable Clash Detection & Configurable Substitute Allocator', function () {

    it('detects section/teacher/room clashes, enforces leave & allocator weights, handles cancel-and-reassign, and enforces MySQL CHECK constraints', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_s8tt_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Timetable School '.$suffix,
                'slug' => 'tt-'.$suffix,
                'domain' => "tt-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $institution = Institution::query()->firstOrFail();
            $mainCampus = Campus::query()->where('is_primary', true)->firstOrFail();
            $juniorCampus = Campus::query()->create([
                'institution_id' => $institution->id,
                'code' => 'JUNIOR',
                'name' => 'Junior Campus',
                'is_primary' => false,
                'is_active' => true,
            ]);

            $coordinator = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Coordinator',
                'email' => 'coord@tt.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $coordinator->assignRole('academic_coordinator');

            $principal = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Principal',
                'email' => 'prin@tt.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $principal->assignRole('principal');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => 'Session 2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);

            $unit9 = app(AcademicUnitService::class)->create(['code' => 'CLS-9', 'name' => 'Class 9', 'unit_type' => 'class', 'display_order' => 9]);
            $unit10 = app(AcademicUnitService::class)->create(['code' => 'CLS-10', 'name' => 'Class 10', 'unit_type' => 'class', 'display_order' => 10]);

            $sec9A = app(SectionService::class)->save(['campus_id' => $mainCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'name' => 'A']);
            $sec9B = app(SectionService::class)->save(['campus_id' => $mainCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'name' => 'B']);
            $sec10A = app(SectionService::class)->save(['campus_id' => $mainCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit10->id, 'name' => 'A']);
            $secJun = app(SectionService::class)->save(['campus_id' => $juniorCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'name' => 'J']);

            $math = Subject::query()->create(['code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'core', 'is_active' => true]);
            $eng = Subject::query()->create(['code' => 'ENG', 'name' => 'English', 'subject_type' => 'language', 'is_active' => true]);

            $staffSvc = app(StaffDirectoryService::class);
            $absentTeacher = $staffSvc->save(['primary_campus_id' => $mainCampus->id, 'staff_code' => 'STF-ABS', 'full_name' => 'Absent Math Teacher', 'designation' => 'TGT Math', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);
            $bestMatch = $staffSvc->save(['primary_campus_id' => $mainCampus->id, 'staff_code' => 'STF-BEST', 'full_name' => 'Best Same Subject & Unit', 'designation' => 'TGT Math', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);
            $heavyTeacher = $staffSvc->save(['primary_campus_id' => $mainCampus->id, 'staff_code' => 'STF-HEAVY', 'full_name' => 'Busy English Teacher', 'designation' => 'TGT Eng', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);
            $busyOverlapTeacher = $staffSvc->save(['primary_campus_id' => $mainCampus->id, 'staff_code' => 'STF-OVLP', 'full_name' => 'Overlapping Period 1 Teacher', 'designation' => 'TGT Math', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);

            $allocSvc = app(StaffAllocationService::class);
            // Best match teaches MATH in CLS-9 B (same_subject=true, same_unit=true)
            $allocSvc->assignSubjectAndOptionalClassTeacher($mainCampus->id, $session->id, $bestMatch->id, $sec9B->id, $math->id, false, $coordinator->id);
            // Heavy teacher teaches ENG in CLS-10 A
            $allocSvc->assignSubjectAndOptionalClassTeacher($mainCampus->id, $session->id, $heavyTeacher->id, $sec10A->id, $eng->id, false, $coordinator->id);

            /** @var TenantSettingService $settings */
            $settings = app(TenantSettingService::class);
            $settings->putGroup($mainCampus->id, TenantSettingService::GROUP_SUBSTITUTION, TenantSettingService::KEY_RULES, [
                'max_daily_substitutions' => 1,
                'max_weekly_substitutions' => 5,
                'morning_leave_cutoff' => '07:30',
                'weight_same_subject' => 45,
                'weight_same_unit' => 25,
                'weight_low_daily_load' => 20,
                'weight_low_weekly_load' => 10,
            ]);

            /** @var TimetableService $tt */
            $tt = app(TimetableService::class);

            // Auto-populated Bell Schedule starts_at/ends_at for Period 1 (08:00-08:40)
            $monP1Slot = $tt->saveSlot([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec9A->id,
                'subject_id' => $math->id,
                'staff_member_id' => $absentTeacher->id,
                'day_of_week' => 1, // Monday
                'period_number' => 1,
                'room_code' => 'R-101',
            ], actorUserId: $coordinator->id);

            expect($monP1Slot->starts_at)->toBe('08:00:00');
            expect($monP1Slot->ends_at)->toBe('08:40:00');

            // Overlapping slot for $busyOverlapTeacher during Monday 08:20-09:00 in sec9B
            $tt->saveSlot([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec9B->id,
                'subject_id' => $eng->id,
                'staff_member_id' => $busyOverlapTeacher->id,
                'day_of_week' => 1,
                'period_number' => 1,
                'starts_at' => '08:20',
                'ends_at' => '09:00',
                'room_code' => 'R-102',
            ], actorUserId: $coordinator->id);

            // Heavy teacher teaches Periods 2, 3, 4 on Monday & Tuesday so low-load differentiates
            foreach ([2, 3, 4] as $p) {
                $tt->saveSlot([
                    'campus_id' => $mainCampus->id,
                    'academic_session_id' => $session->id,
                    'section_id' => $sec10A->id,
                    'subject_id' => $eng->id,
                    'staff_member_id' => $heavyTeacher->id,
                    'day_of_week' => 1,
                    'period_number' => $p,
                    'room_code' => 'R-201',
                ], actorUserId: $coordinator->id);
            }

            // 1. Section period / overlap clash blocked
            expect(fn () => $tt->saveSlot([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec9A->id,
                'subject_id' => $eng->id,
                'staff_member_id' => $bestMatch->id,
                'day_of_week' => 1,
                'period_number' => 2,
                'starts_at' => '08:15',
                'ends_at' => '08:55',
                'room_code' => 'R-999',
            ]))->toThrow(TimetableConflictException::class);

            // 2. Teacher double-booking across JUNIOR campus in same Monday overlapping window blocked
            expect(fn () => $tt->saveSlot([
                'campus_id' => $juniorCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $secJun->id,
                'subject_id' => $math->id,
                'staff_member_id' => $absentTeacher->id,
                'day_of_week' => 1,
                'period_number' => 1,
                'starts_at' => '08:10',
                'ends_at' => '08:50',
                'room_code' => 'J-101',
            ]))->toThrow(TimetableConflictException::class);

            // 3. Room double-booking in same campus overlapping time blocked
            expect(fn () => $tt->saveSlot([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec10A->id,
                'subject_id' => $eng->id,
                'staff_member_id' => $bestMatch->id,
                'day_of_week' => 1,
                'period_number' => 1,
                'starts_at' => '08:00',
                'ends_at' => '08:40',
                'room_code' => 'R-101',
            ]))->toThrow(TimetableConflictException::class);

            // 4. Leave workflow: Submit + Self-approval guard + Distinct Checker + StaffAttendanceRecord sync
            Event::fake([StaffLeaveApproved::class, SubstitutionAssigned::class]);

            $submitLeave = app(SubmitStaffLeaveAction::class);
            $leave = $submitLeave->execute(
                staffMemberId: $absentTeacher->id,
                leaveType: 'casual',
                startsOn: '2026-08-10', // Monday
                endsOn: '2026-08-10',
                reason: 'Family urgency',
                requestedByUserId: $coordinator->id,
            );

            $decideLeave = app(DecideStaffLeaveAction::class);
            expect(fn () => $decideLeave->approve($leave, $coordinator->id))
                ->toThrow(LogicException::class);

            $approvedLeave = $decideLeave->approve($leave, $principal->id, 'principal', 'Approved');
            expect($approvedLeave->status)->toBe('approved');
            Event::assertDispatched(StaffLeaveApproved::class);

            expect(StaffAttendanceRecord::query()
                ->where('staff_member_id', $absentTeacher->id)
                ->whereDate('attendance_date', '2026-08-10')
                ->value('status'))->toBe('on_leave');

            // 5. Safeguard #2: Wrong day-of-week & outside session bounds blocked
            /** @var SubstituteAllocatorService $allocator */
            $allocator = app(SubstituteAllocatorService::class);
            expect(fn () => $allocator->rankCandidates($monP1Slot, '2026-08-11')) // Tuesday != Mon
                ->toThrow(InvalidArgumentException::class);
            expect(fn () => $allocator->rankCandidates($monP1Slot, '2025-08-11')) // Outside 2026-27
                ->toThrow(InvalidArgumentException::class);

            // 6. Ranking order & exclusions on Monday 2026-08-10
            $ranked = $allocator->rankCandidates($monP1Slot, '2026-08-10');
            $rankedIds = array_column($ranked, 'staff_member_id');

            expect($rankedIds)->not->toContain($absentTeacher->id); // original & on leave
            expect($rankedIds)->not->toContain($busyOverlapTeacher->id); // 08:20-09:00 overlaps 08:00-08:40
            expect($ranked[0]['staff_member_id'])->toBe($bestMatch->id); // 45 + 25 + (8 * 20) + (35 * 10) = 580
            expect($ranked[0]['same_subject'])->toBeTrue();
            expect($ranked[0]['same_unit'])->toBeTrue();
            expect($ranked[0]['score'])->toBe(580);
            expect($ranked[1]['staff_member_id'])->toBe($heavyTeacher->id);
            expect($ranked[1]['score'])->toBe(420); // 0 + 0 + (5 * 20) + (32 * 10) = 420

            // 7. Assign substitute + Active-only uniqueness + Cancel & Reassign cleanly (Safeguard #1)
            /** @var AssignSubstituteAction $assignSub */
            $assignSub = app(AssignSubstituteAction::class);
            $assignment1 = $assignSub->execute($monP1Slot, '2026-08-10', $bestMatch->id, $coordinator->id, 'academic_coordinator');
            expect($assignment1->status)->toBe('assigned');
            Event::assertDispatched(SubstitutionAssigned::class);

            // Duplicate active assignment on same slot+date blocked
            expect(fn () => $assignSub->execute($monP1Slot, '2026-08-10', $heavyTeacher->id, $coordinator->id))
                ->toThrow(SubstitutionConflictException::class);

            // Safeguard #1: cancelling allows clean reassignment without hitting UNIQUE
            $cancelled = $assignSub->cancel($assignment1, $coordinator->id, 'academic_coordinator', 'Changed plan');
            expect($cancelled->status)->toBe('cancelled');

            $assignment2 = $assignSub->execute($monP1Slot, '2026-08-10', $heavyTeacher->id, $coordinator->id, 'academic_coordinator');
            expect($assignment2->status)->toBe('assigned');
            expect(SubstitutionAssignment::query()->where('timetable_slot_id', $monP1Slot->id)->count())->toBe(2);

            // Workload cap = 1 on MAIN -> heavyTeacher now excluded on another concurrent/same-day slot
            $monP2OtherSlot = $tt->saveSlot([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec9A->id,
                'subject_id' => $math->id,
                'staff_member_id' => $absentTeacher->id,
                'day_of_week' => 1,
                'period_number' => 2,
                'room_code' => 'R-101',
            ], actorUserId: $coordinator->id);
            $rankedP2 = $allocator->rankCandidates($monP2OtherSlot, '2026-08-10');
            expect(array_column($rankedP2, 'staff_member_id'))->not->toContain($heavyTeacher->id);

            // 8. MySQL 8.4 CHECK constraints at DB level (bypassing app validation)
            expect(fn () => DB::connection('tenant')->table('staff_leave_requests')->insert([
                'campus_id' => $mainCampus->id,
                'staff_member_id' => $bestMatch->id,
                'leave_type' => 'casual',
                'starts_on' => '2026-08-15',
                'ends_on' => '2026-08-10',
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]))->toThrow(QueryException::class);

            expect(fn () => DB::connection('tenant')->table('substitution_assignments')->insert([
                'campus_id' => $mainCampus->id,
                'timetable_slot_id' => $monP2OtherSlot->id,
                'substitution_date' => '2026-08-10',
                'original_staff_id' => $absentTeacher->id,
                'substitute_staff_id' => $absentTeacher->id,
                'assigned_by_user_id' => $coordinator->id,
                'status' => 'assigned',
                'created_at' => now(),
                'updated_at' => now(),
            ]))->toThrow(QueryException::class);

            expect(fn () => DB::connection('tenant')->table('attendance_sessions')->insert([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'section_id' => $sec9A->id,
                'timetable_slot_id' => $monP1Slot->id,
                'attendance_mode' => 'daily',
                'attendance_date' => '2026-08-10',
                'taken_by_user_id' => $coordinator->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]))->toThrow(QueryException::class);

            // 9. Audit chain verification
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
