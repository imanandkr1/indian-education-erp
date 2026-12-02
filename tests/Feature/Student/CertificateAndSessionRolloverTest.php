<?php

declare(strict_types=1);

use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\PromotionRuleService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Exceptions\SelfApprovalException;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Actions\ExecuteSessionRolloverAction;
use App\Modules\Student\Actions\IssueCertificateAction;
use App\Modules\Student\Actions\RequestCertificateCancellationAction;
use App\Modules\Student\Actions\RequestTransferCertificateAction;
use App\Modules\Student\Contracts\DuesClearanceCheckerInterface;
use App\Modules\Student\Exceptions\OutstandingDuesException;
use App\Modules\Student\Exceptions\UnsafeCertificateTemplateException;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\Services\CertificateGenerationService;
use App\Modules\Student\Services\SessionRolloverService;
use App\Modules\Student\States\ActiveState;
use App\Modules\Student\States\AlumniState;
use App\Modules\Student\States\TransferredState;
use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\PdfRendererInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stage 7 Bilingual Certificate Engine (XSS/SSRF Hardening, Dues Clearance, Maker-Checker TC & Cancellation)
 * and Academic Session Rollover (Promotion, Detention, Graduation, Idempotency & Period Lock) Tests.
 *
 * Run: php artisan test --filter=CertificateAndSessionRolloverTest
 */
function certRollProvision(array &$tenantIds, array &$dbs): Tenant
{
    $suffix = strtolower(Str::random(6));
    $dbName = "erp_cr_{$suffix}";
    /** @var CreateTenantWithDatabaseAction $provisioner */
    $provisioner = app(CreateTenantWithDatabaseAction::class);
    $tenant = $provisioner->execute([
        'name' => 'Vidya Cert Test '.$suffix,
        'slug' => 'cr-'.$suffix,
        'domain' => "cr-{$suffix}.erp.test",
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
function certRollCleanup(array $tenantIds, array $dbs): void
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

describe('Bilingual Certificate Engine & Academic Session Rollover', function () {

    it('hardens templates against XSS/SSRF, checks dues clearance, and enforces Maker-Checker TC & Certificate Cancellation', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = certRollProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);
            Storage::fake('tenant_s3');

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();

            $admin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Admin Maker',
                'email' => 'admin@cert.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            $principal = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Principal Checker',
                'email' => 'principal@cert.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $principal->assignRole('principal');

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

            $student = app(AdmitStudentAction::class)->execute([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'section_id' => $section->id,
                'full_name' => '<script>alert("xss")</script> Aarav',
                'date_of_birth' => '2011-05-14',
                'gender' => 'male',
                'guardian_name' => 'Rajesh',
                'guardian_phone' => '9811000010',
            ], (int) $admin->id, 'school_admin');

            /** @var StudentEnrollment $enrollment */
            $enrollment = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();

            // Safeguard #2: Unsafe certificate templates rejected before Chromium invocation
            /** @var CertificateGenerationService $certService */
            $certService = app(CertificateGenerationService::class);
            expect(fn () => $certService->assertTemplateSafe('<p>Hi</p><script>fetch("http://evil")</script>'))
                ->toThrow(UnsafeCertificateTemplateException::class);
            expect(fn () => $certService->assertTemplateSafe('<img src="http://169.254.169.254/latest/meta-data">'))
                ->toThrow(UnsafeCertificateTemplateException::class);
            expect(fn () => $certService->assertTemplateSafe('<iframe src="file:///etc/passwd"></iframe>'))
                ->toThrow(UnsafeCertificateTemplateException::class);

            $bonafideTpl = CertificateTemplate::query()->create([
                'code' => 'BON-BI',
                'name' => 'Bilingual Bonafide',
                'certificate_type' => 'bonafide',
                'html_template' => '<div>अध्ययन प्रमाण-पत्र: {{student_name}} ({{serial_number}})</div>',
                'locale' => 'bi',
                'is_active' => true,
            ]);
            $tcTpl = CertificateTemplate::query()->create([
                'code' => 'TC-BI',
                'name' => 'Bilingual TC',
                'certificate_type' => 'tc',
                'html_template' => '<div>स्थानांतरण प्रमाण-पत्र: {{student_name}} | Reason: {{leaving_reason}}</div>',
                'locale' => 'bi',
                'is_active' => true,
            ]);

            /** @var FakePdfRenderer $fakePdf */
            $fakePdf = app(FakePdfRenderer::class);
            app()->instance(PdfRendererInterface::class, $fakePdf);

            $bonafideIssue = app(IssueCertificateAction::class)->execute(
                student: $student,
                enrollment: $enrollment,
                template: $bonafideTpl,
                actorUserId: (int) $admin->id,
                actorRole: 'school_admin',
            );

            expect(strlen($bonafideIssue->verification_token))->toBe(64);
            expect(ctype_xdigit($bonafideIssue->verification_token))->toBeTrue();
            Storage::disk('tenant_s3')->assertExists($bonafideIssue->s3_path);
            expect($fakePdf->lastRenderedHtml)
                ->toContain('Content-Security-Policy')
                ->toContain('अध्ययन प्रमाण-पत्र')
                ->toContain('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
                ->not->toContain('<script>alert');

            // Dues clearance blocks TC issuance cleanly unless Principal waiver is active
            app()->instance(DuesClearanceCheckerInterface::class, new class implements DuesClearanceCheckerInterface
            {
                public function checkStudentDues(int $studentId): array
                {
                    return ['cleared' => false, 'balance_paisa' => 250000];
                }
            });

            expect(fn () => app(RequestTransferCertificateAction::class)->execute(
                student: $student,
                enrollment: $enrollment,
                tcTemplate: $tcTpl,
                makerUserId: (int) $admin->id,
                leavingReason: 'Parent relocation to Pune',
                effectiveLeavingOn: '2026-09-30',
                waiverApproved: false,
            ))->toThrow(OutstandingDuesException::class);

            $tcApprovalId = app(RequestTransferCertificateAction::class)->execute(
                student: $student,
                enrollment: $enrollment,
                tcTemplate: $tcTpl,
                makerUserId: (int) $admin->id,
                leavingReason: 'Parent relocation to Pune',
                effectiveLeavingOn: '2026-09-30',
                waiverApproved: true,
            );

            /** @var ApprovalService $approvalService */
            $approvalService = app(ApprovalService::class);
            /** @var ApprovalRequest $tcReq */
            $tcReq = ApprovalRequest::query()->findOrFail($tcApprovalId);

            // Maker cannot self-approve TC
            expect(fn () => $approvalService->approve($tcReq, $admin, 'Self approving'))
                ->toThrow(SelfApprovalException::class);

            // Distinct Principal approves -> Student transitioned to TransferredState + PDF written
            $approvalService->approve($tcReq, $principal, 'Cleared by Principal after concession');
            expect($student->fresh()->lifecycle_state)->toBeInstanceOf(TransferredState::class);
            expect($enrollment->fresh()->enrollment_status)->toBe('transferred');

            // Certificate cancellation also requires Maker-Checker
            $cancelReqId = app(RequestCertificateCancellationAction::class)->execute(
                issue: $bonafideIssue,
                makerUserId: (int) $admin->id,
                reason: 'Student requested updated spelling correction',
            );
            /** @var ApprovalRequest $cancelReq */
            $cancelReq = ApprovalRequest::query()->findOrFail($cancelReqId);
            $approvalService->approve($cancelReq, $principal, 'Approved cancellation');

            expect($bonafideIssue->fresh()->status)->toBe('cancelled');
            expect($bonafideIssue->fresh()->cancelled_at)->not->toBeNull();

            tenancy()->end();
            $this->artisan('erp:audit-verify', ['--tenant' => $tenant->id])->assertExitCode(0);
        } finally {
            certRollCleanup($tenantIds, $dbs);
        }
    });

    it('executes Session Rollover cleanly (promote, detain, alumni), preserves history, stays idempotent on repeat runs, and respects Period Lock', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = certRollProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();
            $principal = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Principal',
                'email' => 'p@roll.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $principal->assignRole('principal');

            $sessionService = app(AcademicSessionService::class);
            $session26 = $sessionService->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $session27 = $sessionService->createSession([
                'session_code' => '2027-28',
                'name' => '2027-28',
                'starts_on' => '2027-04-01',
                'ends_on' => '2028-03-31',
                'is_current' => false,
            ]);

            $unitService = app(AcademicUnitService::class);
            $cls4 = $unitService->create(['code' => 'CLS-4', 'name' => 'Class 4', 'unit_type' => 'class', 'display_order' => 4]);
            $cls5 = $unitService->create(['code' => 'CLS-5', 'name' => 'Class 5', 'unit_type' => 'class', 'display_order' => 5]);
            $cls12 = $unitService->create(['code' => 'CLS-12', 'name' => 'Class 12', 'unit_type' => 'class', 'display_order' => 12, 'is_terminal' => true]);

            $secService = app(SectionService::class);
            $sec4Old = $secService->save(['campus_id' => $campus->id, 'academic_session_id' => $session26->id, 'academic_unit_id' => $cls4->id, 'name' => 'A']);
            $sec12Old = $secService->save(['campus_id' => $campus->id, 'academic_session_id' => $session26->id, 'academic_unit_id' => $cls12->id, 'name' => 'A']);

            $sec4New = $secService->save(['campus_id' => $campus->id, 'academic_session_id' => $session27->id, 'academic_unit_id' => $cls4->id, 'name' => 'A']);
            $sec5New = $secService->save(['campus_id' => $campus->id, 'academic_session_id' => $session27->id, 'academic_unit_id' => $cls5->id, 'name' => 'A']);

            app(PromotionRuleService::class)->save([
                'academic_session_id' => $session26->id,
                'from_academic_unit_id' => $cls4->id,
                'to_academic_unit_id' => $cls5->id,
                'min_attendance_percentage' => '75.00',
                'min_pass_percentage' => '33.00',
            ]);
            app(PromotionRuleService::class)->save([
                'academic_session_id' => $session26->id,
                'from_academic_unit_id' => $cls12->id,
                'to_academic_unit_id' => null,
                'min_attendance_percentage' => '75.00',
                'min_pass_percentage' => '33.00',
            ]);

            $admit = app(AdmitStudentAction::class);
            $promoStu = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session26->id, 'academic_unit_id' => $cls4->id, 'section_id' => $sec4Old->id,
                'full_name' => 'Promoted Kid', 'date_of_birth' => '2016-01-01', 'gender' => 'female', 'roll_number' => '4A01',
                'guardian_name' => 'P1', 'guardian_phone' => '9811100001',
            ], (int) $principal->id);

            $detainStu = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session26->id, 'academic_unit_id' => $cls4->id, 'section_id' => $sec4Old->id,
                'full_name' => 'Detained Kid', 'date_of_birth' => '2016-02-01', 'gender' => 'male', 'roll_number' => '4A02',
                'guardian_name' => 'P2', 'guardian_phone' => '9811100002',
            ], (int) $principal->id);

            $alumniStu = $admit->execute([
                'campus_id' => $campus->id, 'academic_session_id' => $session26->id, 'academic_unit_id' => $cls12->id, 'section_id' => $sec12Old->id,
                'full_name' => 'Graduating Senior', 'date_of_birth' => '2008-03-01', 'gender' => 'male', 'roll_number' => '12A01',
                'guardian_name' => 'P3', 'guardian_phone' => '9811100003',
            ], (int) $principal->id);

            $preview = app(SessionRolloverService::class)->preview((int) $session26->id, (int) $session27->id, (int) $campus->id);
            expect($preview)->toBe([
                'eligible_total' => 3,
                'would_promote' => 2,
                'would_graduate' => 1,
                'would_skip' => 0,
            ]);

            $rolloverAction = app(ExecuteSessionRolloverAction::class);
            $batch = $rolloverAction->execute(
                sourceSessionId: (int) $session26->id,
                targetSessionId: (int) $session27->id,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
                campusId: (int) $campus->id,
                decisionsByStudentId: [
                    (int) $detainStu->id => 'detain',
                ],
            );

            expect($batch->promoted_count)->toBe(1);
            expect($batch->detained_count)->toBe(1);
            expect($batch->alumni_count)->toBe(1);

            // Historical 2026-27 placements remain untouched alongside new 2027-28 placements
            $oldPromoEnr = StudentEnrollment::query()->where('student_id', $promoStu->id)->where('academic_session_id', $session26->id)->firstOrFail();
            $newPromoEnr = StudentEnrollment::query()->where('student_id', $promoStu->id)->where('academic_session_id', $session27->id)->firstOrFail();
            expect($oldPromoEnr->academic_unit_id)->toBe($cls4->id);
            expect($oldPromoEnr->enrollment_status)->toBe('promoted');
            expect($newPromoEnr->academic_unit_id)->toBe($cls5->id);
            expect($newPromoEnr->section_id)->toBe($sec5New->id);
            expect($promoStu->fresh()->lifecycle_state)->toBeInstanceOf(ActiveState::class);

            $newDetainEnr = StudentEnrollment::query()->where('student_id', $detainStu->id)->where('academic_session_id', $session27->id)->firstOrFail();
            expect($newDetainEnr->academic_unit_id)->toBe($cls4->id);
            expect($newDetainEnr->section_id)->toBe($sec4New->id);

            expect($alumniStu->fresh()->lifecycle_state)->toBeInstanceOf(AlumniState::class);

            // Safeguard #4 Idempotency: Repeat run skips all existing enrollments cleanly
            $repeatBatch = $rolloverAction->execute(
                sourceSessionId: (int) $session26->id,
                targetSessionId: (int) $session27->id,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
                campusId: (int) $campus->id,
            );
            expect($repeatBatch->promoted_count)->toBe(0);
            expect($repeatBatch->detained_count)->toBe(0);
            expect($repeatBatch->alumni_count)->toBe(0);

            // Period Lock on target session blocks rollover cleanly
            app(AcademicLockService::class)->lock(
                sessionId: (int) $session27->id,
                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            );

            expect(fn () => $rolloverAction->execute(
                sourceSessionId: (int) $session26->id,
                targetSessionId: (int) $session27->id,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            ))->toThrow(PeriodLockedException::class);
        } finally {
            certRollCleanup($tenantIds, $dbs);
        }
    });
});
