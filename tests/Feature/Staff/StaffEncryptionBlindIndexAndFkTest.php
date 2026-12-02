<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Models\Tenant\StaffQualification;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Support\Security\BlindIndexService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 7 Staff Encryption, EncryptedPaisaCast, Blind Index, PiiRevealService & Deferred FK Tests.
 *
 * Run: php artisan test --filter=StaffEncryptionBlindIndexAndFkTest
 */
function staffTestProvision(array &$tenantIds, array &$dbs): Tenant
{
    $suffix = strtolower(Str::random(6));
    $dbName = "erp_stf_{$suffix}";
    /** @var CreateTenantWithDatabaseAction $provisioner */
    $provisioner = app(CreateTenantWithDatabaseAction::class);
    $tenant = $provisioner->execute([
        'name' => 'Staff Test '.$suffix,
        'slug' => 'stf-'.$suffix,
        'domain' => "stf-{$suffix}.erp.test",
        'tenancy_db_name' => $dbName,
        'is_demo_sandbox' => true,
    ]);

    $tenantIds[] = $tenant->id;
    $dbs[] = $dbName;

    return $tenant;
}

/**
 * @param  list<string>  $tenantIds
 * @param  list<string>  $dbs
 */
function staffTestCleanup(array $tenantIds, array $dbs): void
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

        foreach ($dbs as $dbName) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        }
    }
}

describe('Staff Directory, Encryption, Blind Index & Deferred Class-Teacher FK', function () {

    it('encrypts PAN/bank/IFSC and Paisa salaries into TEXT, resolves exact PAN via BlindIndexService, and audits PiiRevealService', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = staffTestProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();

            $admin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'School Admin',
                'email' => 'admin@stf.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            $teacherUser = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Subject Teacher',
                'email' => 'teacher@stf.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $teacherUser->assignRole('subject_teacher');

            $dept = StaffDepartment::query()->create([
                'campus_id' => $campus->id,
                'code' => 'SCI',
                'name' => 'Sciences',
                'is_active' => true,
            ]);

            /** @var StaffDirectoryService $directoryService */
            $directoryService = app(StaffDirectoryService::class);
            $staff = $directoryService->save(
                attributes: [
                    'primary_campus_id' => $campus->id,
                    'staff_department_id' => $dept->id,
                    'user_id' => $teacherUser->id,
                    'staff_code' => 'STF-TEST-01',
                    'full_name' => 'Dr. Vikram Seth',
                    'designation' => 'PGT Physics',
                    'staff_category' => 'teaching',
                    'joining_on' => '2024-04-01',
                    'status' => 'active',
                    'pan_number' => 'abcde1234f',
                    'bank_account_number' => '998877665544',
                    'ifsc_code' => 'SBIN0001421',
                    'encrypted_base_salary_paisa' => 5500000,
                    'encrypted_allowances_paisa' => 1250000,
                ],
                existing: null,
                actorUserId: (int) $admin->id,
                actorRole: 'school_admin',
            );

            // Model decrypts cleanly in PHP
            expect($staff->pan_number)->toBe('ABCDE1234F');
            expect($staff->bank_account_number)->toBe('998877665544');
            expect($staff->encrypted_base_salary_paisa)->toBe(5500000);
            expect($staff->encrypted_allowances_paisa)->toBe(1250000);
            expect($staff->encrypted_gross_salary_paisa)->toBe(6750000);

            // Raw DB stores ciphertext ONLY (zero plaintext PAN or integer salary)
            $rawRow = DB::connection('tenant')->table('staff_members')->where('id', $staff->id)->first();
            expect($rawRow->pan_number)->not->toBe('ABCDE1234F');
            expect($rawRow->bank_account_number)->not->toBe('998877665544');
            expect($rawRow->encrypted_base_salary_paisa)->not->toBe('5500000');
            expect($rawRow->encrypted_gross_salary_paisa)->not->toBe('6750000');

            // Blind index exact lookup works case-insensitively
            $expectedHash = app(BlindIndexService::class)->generateHex('ABCDE1234F');
            expect($rawRow->pan_number_hash)->toBe($expectedHash);
            expect($directoryService->findByPanNumber('abcde1234f')?->id)->toBe($staff->id);

            // PiiRevealService masks & authorizes cleanly + never leaks plaintext in audit log
            /** @var PiiRevealService $revealService */
            $revealService = app(PiiRevealService::class);
            expect($revealService->maskValue('pan_number', $staff->pan_number))->toBe('XXXXXX234F');
            expect($revealService->maskValue('bank_account_number', $staff->bank_account_number))->toBe('XXXXXXXX5544');

            expect(fn () => $revealService->reveal(
                actor: $teacherUser,
                subjectType: StaffMember::class,
                subjectId: (int) $staff->id,
                fieldName: 'pan_number',
                rawValue: (string) $staff->pan_number,
                revealReason: 'Attempting unauthorized check',
            ))->toThrow(AuthorizationException::class);

            $revealedPan = $revealService->reveal(
                actor: $admin,
                subjectType: StaffMember::class,
                subjectId: (int) $staff->id,
                fieldName: 'pan_number',
                rawValue: (string) $staff->pan_number,
                revealReason: 'TDS Form-16 verification',
                campusId: (int) $campus->id,
            );
            expect($revealedPan)->toBe('ABCDE1234F');

            $revealAudit = AuditLog::query()
                ->where('event_type', 'sensitive_pii_revealed')
                ->where('auditable_id', $staff->id)
                ->latest('id')
                ->firstOrFail();

            expect(json_encode($revealAudit->payload_json))->not->toContain('ABCDE1234F');

            StaffQualification::query()->create([
                'staff_member_id' => $staff->id,
                'degree' => 'Ph.D. Physics',
                'institution_name' => 'IIT Delhi',
                'completion_year' => 2015,
            ]);
            expect($staff->qualifications()->count())->toBe(1);

            tenancy()->end();
            $this->artisan('erp:audit-verify', ['--tenant' => $tenant->id])->assertExitCode(0);
        } finally {
            staffTestCleanup($tenantIds, $dbs);
        }
    });

    it('populates deferred sections.class_teacher_staff_id FK via StaffAllocationService and enforces campus policies', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = staffTestProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            $campusA = Campus::query()->where('is_primary', true)->firstOrFail();
            $campusB = Campus::query()->create([
                'institution_id' => $campusA->institution_id,
                'name' => 'South Wing',
                'code' => 'SOUTH',
                'is_primary' => false,
                'is_active' => true,
            ]);

            $admin = User::query()->create([
                'default_campus_id' => $campusA->id,
                'name' => 'Admin',
                'email' => 'admin@fk.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            $campusATeacher = User::query()->create([
                'default_campus_id' => $campusA->id,
                'name' => 'Teacher A',
                'email' => 'ta@fk.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $campusATeacher->assignRole('academic_coordinator');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => 'Session 2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $unit = app(AcademicUnitService::class)->create([
                'code' => 'CLS-10',
                'name' => 'Class 10',
                'unit_type' => 'class',
                'display_order' => 10,
            ]);
            $sectionA = app(SectionService::class)->save([
                'campus_id' => $campusA->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'A',
            ]);
            $subject = Subject::query()->create([
                'code' => 'PHY',
                'name' => 'Physics',
                'subject_type' => 'core',
            ]);

            /** @var StaffDirectoryService $dir */
            $dir = app(StaffDirectoryService::class);
            $staffA = $dir->save([
                'primary_campus_id' => $campusA->id,
                'staff_code' => 'STF-A',
                'full_name' => 'Teacher Alpha',
                'designation' => 'TGT Physics',
                'staff_category' => 'teaching',
                'joining_on' => '2025-04-01',
                'status' => 'active',
            ]);
            $staffB = $dir->save([
                'primary_campus_id' => $campusB->id,
                'staff_code' => 'STF-B',
                'full_name' => 'Teacher Beta',
                'designation' => 'TGT Maths',
                'staff_category' => 'teaching',
                'joining_on' => '2025-04-01',
                'status' => 'active',
            ]);

            /** @var StaffAllocationService $alloc */
            $alloc = app(StaffAllocationService::class);
            $alloc->assignSubjectAndOptionalClassTeacher(
                campusId: (int) $campusA->id,
                academicSessionId: (int) $session->id,
                staffMemberId: (int) $staffA->id,
                sectionId: (int) $sectionA->id,
                subjectId: (int) $subject->id,
                isClassTeacher: true,
                actorUserId: (int) $admin->id,
                actorRole: 'school_admin',
            );

            expect($sectionA->fresh()->class_teacher_staff_id)->toBe($staffA->id);

            // Deferred FK rejects assigning an invalid staff_member ID on sections.class_teacher_staff_id
            expect(fn () => DB::connection('tenant')->table('sections')->where('id', $sectionA->id)->update(['class_teacher_staff_id' => 999999]))
                ->toThrow(QueryException::class);

            // Campus-scoped coordinator can manage Campus A staff, blocked from Campus B staff
            expect(Gate::forUser($campusATeacher)->allows('update', $staffA))->toBeTrue();
            expect(Gate::forUser($campusATeacher)->allows('update', $staffB))->toBeFalse();
        } finally {
            staffTestCleanup($tenantIds, $dbs);
        }
    });
});
