<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Models\Tenant\SubjectEnrollment;
use App\Modules\Academic\Models\Tenant\SubjectGroup;
use App\Modules\Academic\Models\Tenant\SubjectGroupItem;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\Services\AdmissionsService;
use App\Modules\Student\Services\DocumentVaultService;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\Student\States\ActiveState;
use App\Modules\Student\States\EnquiryState;
use App\Modules\Student\States\PromotedState;
use App\Modules\Student\States\VerifiedState;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\ModelStates\Exceptions\CouldNotPerformTransition;

/**
 * Stage 7 Admissions Pipeline, Student Lifecycle States, Sibling Linkage,
 * Guardian Portal API, Consent Deferred FK & Document Vault Tests.
 *
 * Run: php artisan test --filter=AdmissionLifecycleAndSiblingTest
 */
function stuLifeProvision(array &$tenantIds, array &$dbs): Tenant
{
    $suffix = strtolower(Str::random(6));
    $dbName = "erp_stulife_{$suffix}";
    /** @var CreateTenantWithDatabaseAction $provisioner */
    $provisioner = app(CreateTenantWithDatabaseAction::class);
    $tenant = $provisioner->execute([
        'name' => 'Student Life '.$suffix,
        'slug' => 'stulife-'.$suffix,
        'domain' => "stulife-{$suffix}.erp.test",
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
function stuLifeCleanup(array $tenantIds, array $dbs): void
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

describe('Admissions Pipeline, Lifecycle State Machine, Siblings & Guardian API', function () {

    it('converts enquiry -> verified application -> admitted student, enforces state machine & term_scope_id uniqueness, and blocks raw Aadhaar', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = stuLifeProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();
            $admin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Admin',
                'email' => 'admin@life.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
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
            $section = app(SectionService::class)->save([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'A',
            ]);

            $math = Subject::query()->create(['code' => 'MATH', 'name' => 'Mathematics', 'subject_type' => 'core']);
            $group = SubjectGroup::query()->create(['academic_unit_id' => $unit->id, 'name' => 'Core 10', 'stream_code' => 'CORE']);
            SubjectGroupItem::query()->create(['subject_group_id' => $group->id, 'subject_id' => $math->id, 'is_mandatory' => true, 'display_order' => 1]);

            /** @var AdmissionsService $admissions */
            $admissions = app(AdmissionsService::class);
            $enquiry = $admissions->createEnquiry([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'target_academic_unit_id' => $unit->id,
                'student_name' => 'Aarav Sharma',
                'guardian_name' => 'Rajesh Sharma',
                'guardian_phone' => '9811000099',
            ]);
            $application = $admissions->convertEnquiryToApplication($enquiry, [
                'date_of_birth' => '2011-05-10',
                'gender' => 'male',
            ]);
            $admissions->verifyApplication($application, (int) $admin->id, 'school_admin');

            expect($enquiry->fresh()->status)->toBe('converted');
            expect($application->fresh()->status)->toBe('verified');

            /** @var AdmitStudentAction $admit */
            $admit = app(AdmitStudentAction::class);

            // Raw Aadhaar attribute rejected strictly
            expect(fn () => $admit->execute([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'section_id' => $section->id,
                'aadhaar_number' => '123456789012',
            ], (int) $admin->id))->toThrow(InvalidArgumentException::class);

            $student = $admit->execute([
                'section_id' => $section->id,
                'apaar_id' => '998877665544',
                'udise_pen' => 'PEN1001',
                'roll_number' => '10A01',
            ], (int) $admin->id, 'school_admin', $application->fresh());

            expect($student->lifecycle_state)->toBeInstanceOf(ActiveState::class);
            expect($application->fresh()->status)->toBe('approved');
            expect(app(StudentQueryService::class)->findByApaarId('998877665544')?->id)->toBe($student->id);

            /** @var StudentEnrollment $enrollment */
            $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
            expect(SubjectEnrollment::query()->where('student_enrollment_id', $enrollment->id)->count())->toBe(1);

            // Safeguard #1: MySQL generated term_scope_id prevents duplicate NULL-term subject enrollment
            expect(fn () => SubjectEnrollment::query()->create([
                'student_enrollment_id' => $enrollment->id,
                'subject_id' => $math->id,
                'term_id' => null,
                'enrollment_type' => 'core',
                'status' => 'active',
            ]))->toThrow(QueryException::class);

            // State machine blocks illegal transitions, permits valid ones
            expect(fn () => $student->lifecycle_state->transitionTo(VerifiedState::class))
                ->toThrow(CouldNotPerformTransition::class);
            expect(fn () => $student->lifecycle_state->transitionTo(EnquiryState::class))
                ->toThrow(CouldNotPerformTransition::class);

            $student->lifecycle_state->transitionTo(PromotedState::class);
            expect($student->fresh()->lifecycle_state)->toBeInstanceOf(PromotedState::class);
        } finally {
            stuLifeCleanup($tenantIds, $dbs);
        }
    });

    it('links cross-campus siblings to one guardian, enforces Guardian Sanctum API scoping, deferred parental_consents FK, and tenant_s3 vault', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = stuLifeProvision($tenantIds, $dbs);
            $domain = $tenant->domains()->firstOrFail()->domain;
            tenancy()->initialize($tenant);

            Storage::fake('tenant_s3');

            $mainCampus = Campus::query()->where('is_primary', true)->firstOrFail();
            $juniorCampus = Campus::query()->create([
                'institution_id' => $mainCampus->institution_id,
                'name' => 'Junior Campus',
                'code' => 'JUNIOR',
                'is_primary' => false,
                'is_active' => true,
            ]);

            $admin = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Admin',
                'email' => 'admin@sib.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            $guardianUser = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Rajesh Sharma',
                'email' => 'rajesh@sib.test',
                'phone' => '9811000008',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $guardianUser->assignRole('guardian');

            $otherGuardianUser = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Other Parent',
                'email' => 'other@sib.test',
                'phone' => '9899000001',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $otherGuardianUser->assignRole('guardian');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $cls9 = app(AcademicUnitService::class)->create(['code' => 'CLS-9', 'name' => 'Class 9', 'unit_type' => 'class', 'display_order' => 9]);
            $cls4 = app(AcademicUnitService::class)->create(['code' => 'CLS-4', 'name' => 'Class 4', 'unit_type' => 'class', 'display_order' => 4]);

            $secMain = app(SectionService::class)->save(['campus_id' => $mainCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $cls9->id, 'name' => 'B']);
            $secJun = app(SectionService::class)->save(['campus_id' => $juniorCampus->id, 'academic_session_id' => $session->id, 'academic_unit_id' => $cls4->id, 'name' => 'A']);

            /** @var AdmitStudentAction $admit */
            $admit = app(AdmitStudentAction::class);

            $siblingOne = $admit->execute([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $cls9->id,
                'section_id' => $secMain->id,
                'full_name' => 'Aarav Sharma',
                'date_of_birth' => '2012-07-14',
                'gender' => 'male',
                'apaar_id' => '111122223333',
                'guardian_user_id' => $guardianUser->id,
                'guardian_name' => 'Rajesh Sharma',
                'guardian_phone' => '9811000008',
            ], (int) $admin->id);

            $siblingTwo = $admit->execute([
                'campus_id' => $juniorCampus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $cls4->id,
                'section_id' => $secJun->id,
                'full_name' => 'Ananya Sharma',
                'date_of_birth' => '2017-03-22',
                'gender' => 'female',
                'guardian_name' => 'Rajesh Sharma',
                'guardian_phone' => '9811000008',
            ], (int) $admin->id);

            $unrelatedChild = $admit->execute([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $cls9->id,
                'section_id' => $secMain->id,
                'full_name' => 'Unrelated Student',
                'date_of_birth' => '2012-09-01',
                'gender' => 'male',
                'guardian_user_id' => $otherGuardianUser->id,
                'guardian_name' => 'Other Parent',
                'guardian_phone' => '9899000001',
            ], (int) $admin->id);

            // Siblings share exact single Guardian record across MAIN + JUNIOR campuses
            expect($siblingOne->guardians()->firstOrFail()->id)
                ->toBe($siblingTwo->guardians()->firstOrFail()->id);

            // Deferred FK rejects orphaned student_id in parental_consents
            expect(fn () => DB::connection('tenant')->table('parental_consents')->insert([
                'guardian_id' => $siblingOne->guardians()->firstOrFail()->id,
                'student_id' => 999999,
                'consent_category' => 'alerts',
                'channel' => 'whatsapp',
                'is_granted' => true,
                'purpose_text' => 'Test',
                'policy_version' => '2026.1',
                'verification_method' => 'portal_session',
            ]))->toThrow(QueryException::class);

            // Document Vault stores strictly on tenant_s3 and blocks executables/HTML
            /** @var DocumentVaultService $vault */
            $vault = app(DocumentVaultService::class);
            $doc = $vault->storeStudentDocument(
                student: $siblingOne,
                documentType: 'birth_certificate',
                originalFilename: 'aarav_birth.pdf',
                mimeType: 'application/pdf',
                contents: '%PDF-1.4 Birth Cert Sample',
                verifiedByUserId: (int) $admin->id,
            );
            Storage::disk('tenant_s3')->assertExists($doc->s3_path);
            expect(fn () => $vault->storeStudentDocument(
                student: $siblingOne,
                documentType: 'other',
                originalFilename: 'evil.html',
                mimeType: 'text/html',
                contents: '<script>alert(1)</script>',
            ))->toThrow(InvalidArgumentException::class);

            // Guardian Portal API checks
            $token = $guardianUser->createToken('guardian-app')->plainTextToken;
            tenancy()->end();

            app('auth')->forgetGuards();
            $childrenRes = $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->getJson("http://{$domain}/api/v1/guardian/children");
            $childrenRes->assertStatus(200);
            expect(collect($childrenRes->json('data.children'))->pluck('full_name')->all())
                ->toContain('Aarav Sharma', 'Ananya Sharma')
                ->not->toContain('Unrelated Student');
            expect($childrenRes->json('data.children.0.apaar_id_masked'))->not->toBe('111122223333');

            // Opt-in consent on linked sibling succeeds cleanly
            $putOk = $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->putJson("http://{$domain}/api/v1/consents", [
                    'student_id' => $siblingTwo->id,
                    'consent_category' => 'fee_alerts',
                    'channel' => 'whatsapp',
                    'is_granted' => true,
                ]);
            $putOk->assertStatus(200);

            $getConsents = $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->getJson("http://{$domain}/api/v1/consents?student_id={$siblingTwo->id}");
            $getConsents->assertStatus(200);
            expect(collect($getConsents->json('data.consents'))->where('channel', 'whatsapp')->first()['is_granted'])->toBeTrue();

            // Cross-guardian IDOR blocked (403)
            $putForbidden = $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->putJson("http://{$domain}/api/v1/consents", [
                    'student_id' => $unrelatedChild->id,
                    'consent_category' => 'fee_alerts',
                    'channel' => 'whatsapp',
                    'is_granted' => false,
                ]);
            $putForbidden->assertStatus(403);
        } finally {
            stuLifeCleanup($tenantIds, $dbs);
        }
    });
});
