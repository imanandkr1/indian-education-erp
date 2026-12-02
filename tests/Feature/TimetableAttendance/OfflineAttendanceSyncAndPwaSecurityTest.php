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
use App\Modules\TimetableAttendance\Actions\AssignSubstituteAction;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Models\Tenant\OfflineSyncBatch;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 8 Offline Teacher PWA Shell Security, Minimal Roster API, Canonical Idempotent Sync,
 * Teacher Assignment Authorization & Child/Student Timetable/Attendance API Tests.
 *
 * Run: php artisan test --filter=OfflineAttendanceSyncAndPwaSecurityTest
 */
describe('Offline Attendance Sync & Zero-PII PWA Security', function () {

    it('enforces minimal roster, teacher/substitute scoping, canonical UUID idempotency, Server-Wins conflicts, child APIs, and Zero-PII PWA shell', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $domain = "pwa-{$suffix}.erp.test";
            $dbName = 'erp_s8pwa_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'PWA School '.$suffix,
                'slug' => 'pwa-'.$suffix,
                'domain' => $domain,
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();

            $admin = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Admin', 'email' => 'admin@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $admin->assignRole('school_admin');

            $coordinator = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Coordinator', 'email' => 'coord@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $coordinator->assignRole('academic_coordinator');

            $teacher = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Priya Teacher', 'email' => 'priya@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $teacher->assignRole('class_teacher');

            $otherTeacher = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Rohan Teacher', 'email' => 'rohan@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $otherTeacher->assignRole('subject_teacher');

            $guardianUser = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Rajesh Parent', 'email' => 'parent@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $guardianUser->assignRole('guardian');

            $studentUser = User::query()->create(['default_campus_id' => $campus->id, 'name' => 'Aarav Child', 'email' => 'aarav@pwa.test', 'password' => Hash::make('Secret@123'), 'is_active' => true]);
            $studentUser->assignRole('student');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $unit9 = app(AcademicUnitService::class)->create(['code' => 'CLS-9', 'name' => 'Class 9', 'unit_type' => 'class', 'display_order' => 9]);
            $unit10 = app(AcademicUnitService::class)->create(['code' => 'CLS-10', 'name' => 'Class 10', 'unit_type' => 'class', 'display_order' => 10]);

            $secAssignedA = app(SectionService::class)->save(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'name' => 'A']);
            $secAssignedB = app(SectionService::class)->save(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'name' => 'B']);
            $secUnassigned = app(SectionService::class)->save(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit10->id, 'name' => 'C']);
            $math = Subject::query()->create(['code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'core', 'is_active' => true]);

            $staffSvc = app(StaffDirectoryService::class);
            $priyaStaff = $staffSvc->save(['primary_campus_id' => $campus->id, 'user_id' => $teacher->id, 'staff_code' => 'STF-P1', 'full_name' => 'Priya Teacher', 'designation' => 'TGT', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);
            $rohanStaff = $staffSvc->save(['primary_campus_id' => $campus->id, 'user_id' => $otherTeacher->id, 'staff_code' => 'STF-R1', 'full_name' => 'Rohan Teacher', 'designation' => 'TGT', 'staff_category' => 'teaching', 'joining_on' => '2024-04-01', 'status' => 'active']);

            app(StaffAllocationService::class)->assignSubjectAndOptionalClassTeacher($campus->id, $session->id, $priyaStaff->id, $secAssignedA->id, $math->id, true, $admin->id);
            app(StaffAllocationService::class)->assignSubjectAndOptionalClassTeacher($campus->id, $session->id, $priyaStaff->id, $secAssignedB->id, $math->id, false, $admin->id);

            // Weekly slot for $priyaStaff in $secAssignedA + slot for $rohanStaff in $secUnassigned
            app(TimetableService::class)->saveSlot(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'section_id' => $secAssignedA->id, 'subject_id' => $math->id, 'staff_member_id' => $priyaStaff->id, 'day_of_week' => 1, 'period_number' => 1]);
            $rohanSlot = app(TimetableService::class)->saveSlot(['campus_id' => $campus->id, 'academic_session_id' => $session->id, 'section_id' => $secUnassigned->id, 'subject_id' => $math->id, 'staff_member_id' => $rohanStaff->id, 'day_of_week' => 1, 'period_number' => 2]);

            $admit = app(AdmitStudentAction::class);
            $stuAarav = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'section_id' => $secAssignedA->id,
                'user_id' => $studentUser->id, 'full_name' => 'Aarav Offline Roster', 'date_of_birth' => '2012-07-01', 'gender' => 'male', 'roll_number' => '09A01',
                'apaar_id' => '998877665544', 'guardian_user_id' => $guardianUser->id, 'guardian_name' => 'Rajesh Parent', 'guardian_phone' => '9811998877', 'guardian_email' => 'parent@pwa.test',
            ], $admin->id);
            $stuSecB = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit9->id, 'section_id' => $secAssignedB->id,
                'full_name' => 'Meera Sibling SectionB', 'date_of_birth' => '2012-08-01', 'gender' => 'female', 'roll_number' => '09B01',
                'guardian_name' => 'Another Guardian', 'guardian_phone' => '9811002233',
            ], $admin->id);
            $stuUnassigned = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $unit10->id, 'section_id' => $secUnassigned->id,
                'full_name' => 'Hidden Section Student', 'date_of_birth' => '2011-05-01', 'gender' => 'male', 'roll_number' => '10C01',
                'guardian_name' => 'Third Guardian', 'guardian_phone' => '9811003344',
            ], $admin->id);

            $enrAarav = $stuAarav->enrollments()->firstOrFail();
            $enrSecB = $stuSecB->enrollments()->firstOrFail();
            $enrUnassigned = $stuUnassigned->enrollments()->firstOrFail();

            // Pre-finalize $secAssignedA on 2026-08-10 to test Server-Wins partial conflict in sync
            app(MarkAttendanceAction::class)->markStudentRegister(
                campusId: $campus->id,
                sectionId: $secAssignedA->id,
                attendanceDate: '2026-08-10',
                attendanceMode: 'daily',
                timetableSlotId: null,
                records: [['student_enrollment_id' => $enrAarav->id, 'status' => 'present']],
                actorUserId: $admin->id,
                finalizeImmediately: true,
            );

            $teacherToken = $teacher->createToken('pwa-teacher')->plainTextToken;
            $otherTeacherToken = $otherTeacher->createToken('pwa-other')->plainTextToken;
            $guardianToken = $guardianUser->createToken('guardian')->plainTextToken;
            $studentToken = $studentUser->createToken('student')->plainTextToken;

            tenancy()->end();

            // 1. Safeguard #3: Offline Roster contains ONLY minimal fields and restricts teacher to assigned sections
            app('auth')->forgetGuards();
            $rosterRes = $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/offline-roster?campus_id={$campus->id}&date=2026-08-10");
            $rosterRes->assertStatus(200);

            $sectionsData = $rosterRes->json('data.sections');
            expect(collect($sectionsData)->pluck('section_id')->all())->toBe([$secAssignedA->id, $secAssignedB->id]);
            $firstStudent = $sectionsData[0]['students'][0];
            expect(array_keys($firstStudent))->toBe(['student_enrollment_id', 'student_id', 'roll_number', 'full_name']);
            $rawJson = (string) $rosterRes->getContent();
            expect($rawJson)->not->toContain('9811998877')
                ->not->toContain('998877665544')
                ->not->toContain('parent@pwa.test')
                ->not->toContain('Hidden Section Student');

            // Unassigned section direct fetch returns 403
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/offline-roster?campus_id={$campus->id}&section_id={$secUnassigned->id}&date=2026-08-10")
                ->assertStatus(403)
                ->assertJsonPath('code', 'TEACHER_SECTION_UNAUTHORIZED');

            // 2. Assign $priyaStaff as substitute for $rohanSlot on Monday 2026-08-10 -> Priya gains temporary date-scoped access!
            tenancy()->initialize($tenant);
            app(AssignSubstituteAction::class)->execute($rohanSlot, '2026-08-10', $priyaStaff->id, $coordinator->id);
            tenancy()->end();

            app('auth')->forgetGuards();
            $subRoster = $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/offline-roster?campus_id={$campus->id}&section_id={$secUnassigned->id}&date=2026-08-10");
            $subRoster->assertStatus(200);
            expect($subRoster->json('data.sections.0.students.0.full_name'))->toBe('Hidden Section Student');

            // On Tuesday 2026-08-11 (no substitution), secUnassigned reverts to 403
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/offline-roster?campus_id={$campus->id}&section_id={$secUnassigned->id}&date=2026-08-11")
                ->assertStatus(403);

            // 3. Safeguard #3 Offline Sync: Unassigned section blocked, Mixed batch Server-Wins + Accepted sibling, Canonical UUID idempotency, Payload Mismatch 409, Ownership 403
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$otherTeacherToken}"])
                ->postJson("http://{$domain}/api/v1/attendance/offline-sync", [
                    'client_sync_id' => (string) Str::uuid(),
                    'campus_id' => $campus->id,
                    'batches' => [[
                        'local_batch_key' => 'unauth-1',
                        'section_id' => $secAssignedB->id,
                        'attendance_date' => '2026-08-10',
                        'attendance_mode' => 'daily',
                        'records' => [['student_enrollment_id' => $enrSecB->id, 'status' => 'present']],
                    ]],
                ])
                ->assertStatus(403)
                ->assertJsonPath('code', 'TEACHER_SECTION_UNAUTHORIZED');

            $syncUuid = (string) Str::uuid();
            $syncPayload = [
                'client_sync_id' => $syncUuid,
                'campus_id' => $campus->id,
                'batches' => [
                    [
                        'local_batch_key' => 'batch-finalized-a',
                        'section_id' => $secAssignedA->id,
                        'attendance_date' => '2026-08-10',
                        'attendance_mode' => 'daily',
                        'records' => [['student_enrollment_id' => $enrAarav->id, 'status' => 'absent']],
                    ],
                    [
                        'local_batch_key' => 'batch-open-b',
                        'section_id' => $secAssignedB->id,
                        'attendance_date' => '2026-08-10',
                        'attendance_mode' => 'daily',
                        'records' => [['student_enrollment_id' => $enrSecB->id, 'status' => 'present']],
                    ],
                ],
            ];

            app('auth')->forgetGuards();
            $syncRes = $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->postJson("http://{$domain}/api/v1/attendance/offline-sync", $syncPayload);
            $syncRes->assertStatus(200);
            expect($syncRes->json('data.sync_outcome'))->toBe('partial_conflict');
            expect($syncRes->json('data.accepted'))->toBe(['batch-open-b']);
            expect($syncRes->json('data.rejected_conflicts.0.local_batch_key'))->toBe('batch-finalized-a');
            expect($syncRes->json('data.rejected_conflicts.0.reason_code'))->toBe('SERVER_SESSION_FINALIZED');
            expect($syncRes->json('data.rejected_conflicts.0.server_finalized_at'))->not->toBeNull();

            // Retry same UUID with DIFFERENT key order -> Canonical hash matches -> returns already_synced cleanly
            $reorderedPayload = [
                'campus_id' => $campus->id,
                'client_sync_id' => strtoupper($syncUuid),
                'batches' => [
                    [
                        'records' => [['status' => 'absent', 'student_enrollment_id' => $enrAarav->id]],
                        'attendance_mode' => 'daily',
                        'attendance_date' => '2026-08-10',
                        'section_id' => $secAssignedA->id,
                        'local_batch_key' => 'batch-finalized-a',
                    ],
                    [
                        'records' => [['status' => 'present', 'student_enrollment_id' => $enrSecB->id]],
                        'attendance_mode' => 'daily',
                        'attendance_date' => '2026-08-10',
                        'section_id' => $secAssignedB->id,
                        'local_batch_key' => 'batch-open-b',
                    ],
                ],
            ];
            app('auth')->forgetGuards();
            $retryRes = $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->postJson("http://{$domain}/api/v1/attendance/offline-sync", $reorderedPayload);
            $retryRes->assertStatus(200)
                ->assertJsonPath('data.sync_outcome', 'already_synced');

            // Same UUID with modified payload -> 409 DUPLICATE_UUID_PAYLOAD_MISMATCH
            $tamperedPayload = $syncPayload;
            $tamperedPayload['batches'][1]['records'][0]['status'] = 'absent';
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->postJson("http://{$domain}/api/v1/attendance/offline-sync", $tamperedPayload)
                ->assertStatus(409)
                ->assertJsonPath('code', 'DUPLICATE_UUID_PAYLOAD_MISMATCH');

            // Different user reusing same UUID even for their own authorized section -> 403 SYNC_KEY_OWNERSHIP_CONFLICT
            $otherTeacherUuidCollision = [
                'client_sync_id' => $syncUuid,
                'campus_id' => $campus->id,
                'batches' => [[
                    'local_batch_key' => 'rohan-sec-c',
                    'section_id' => $secUnassigned->id,
                    'attendance_date' => '2026-08-10',
                    'attendance_mode' => 'daily',
                    'records' => [['student_enrollment_id' => $enrUnassigned->id, 'status' => 'present']],
                ]],
            ];
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$otherTeacherToken}"])
                ->postJson("http://{$domain}/api/v1/attendance/offline-sync", $otherTeacherUuidCollision)
                ->assertStatus(403)
                ->assertJsonPath('code', 'SYNC_KEY_OWNERSHIP_CONFLICT');

            // Exactly 1 OfflineSyncBatch persisted for $syncUuid
            tenancy()->initialize($tenant);
            expect(OfflineSyncBatch::query()->count())->toBe(1);
            tenancy()->end();

            // 4. Teacher schedule, Guardian/Student child APIs & IDOR protection
            app('auth')->forgetGuards();
            $schedRes = $this->withHeaders(['Authorization' => "Bearer {$teacherToken}"])
                ->getJson("http://{$domain}/api/v1/timetable/my-schedule?date=2026-08-10");
            $schedRes->assertStatus(200);
            expect($schedRes->json('data.slots'))->toHaveCount(1);
            expect($schedRes->json('data.substitutions.0.role'))->toBe('cover_teacher');

            app('auth')->forgetGuards();
            $childTt = $this->withHeaders(['Authorization' => "Bearer {$guardianToken}"])
                ->getJson("http://{$domain}/api/v1/timetable/child/{$stuAarav->id}");
            $childTt->assertStatus(200);
            expect($childTt->json('data.slots'))->toHaveCount(1);

            app('auth')->forgetGuards();
            $childAtt = $this->withHeaders(['Authorization' => "Bearer {$studentToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/child/{$stuAarav->id}");
            $childAtt->assertStatus(200)
                ->assertJsonPath('data.attendance_percentage', '100.00');

            // Guardian cannot access unrelated child's attendance/timetable
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$guardianToken}"])
                ->getJson("http://{$domain}/api/v1/attendance/child/{$stuUnassigned->id}")
                ->assertStatus(403);
            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$studentToken}"])
                ->getJson("http://{$domain}/api/v1/timetable/child/{$stuSecB->id}")
                ->assertStatus(403);

            // 5. Safeguard #4: PWA Shell host-isolation, session cookie, Zero-PII HTML & SW/IndexedDB safety rules
            // Central host returns 404
            $this->get('http://localhost/pwa/attendance')->assertStatus(404);

            // Tenant host returns 200 with erp_tenant_session and ZERO PII or tokens
            $pwaRes = $this->get("http://{$domain}/pwa/attendance");
            $pwaRes->assertStatus(200);
            $html = (string) $pwaRes->getContent();
            expect($html)->toContain('Teacher Offline Attendance')
                ->not->toContain('Aarav Offline Roster')
                ->not->toContain('9811998877')
                ->not->toContain('998877665544')
                ->not->toContain($teacherToken);

            $setCookies = implode("\n", $pwaRes->headers->all('set-cookie'));
            expect($setCookies)->toContain('erp_tenant_session')->not->toContain('erp_central_session');

            $swCode = file_get_contents(public_path('sw.js'));
            expect($swCode)->toBeString()
                ->toContain('/api/')
                ->toContain('/pwa/')
                ->toContain('/admin')
                ->toContain('/build/');

            $pwaJs = file_get_contents(resource_path('js/pwa.js'));
            expect($pwaJs)->toBeString()
                ->toContain('erp_teacher_attendance_v1')
                ->toContain('status === 401 || res.status === 419')
                ->toContain('wipeAllIndexedDbStores')
                ->toContain('confirmLogoutAndWipe');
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
