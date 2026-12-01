<?php

declare(strict_types=1);

use App\Modules\Academic\Actions\LockAcademicPeriodAction;
use App\Modules\Academic\Actions\RequestAcademicPeriodUnlockAction;
use App\Modules\Academic\Exceptions\DuplicateActivePeriodLockException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\PromotionRuleService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Exceptions\SelfApprovalException;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ApprovalService;
use App\Modules\IAM\Services\AuditVerificationService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 6 Academic Period Lock, Duplicate Guard & Maker-Checker Unlock Tests.
 *
 * Run: php artisan test --filter=AcademicPeriodLockAndMakerCheckerTest
 */
describe('Academic Period Lock & Maker-Checker Unlock', function () {

    it('blocks duplicate active locks, freezes academic writes when locked, and unlocks strictly via Maker-Checker with SHA-256 audit verification', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_aclock_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Lock School '.$suffix,
                'slug' => 'lock-'.$suffix,
                'domain' => "lock-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $campus = Campus::query()->firstOrFail();

            $schoolAdmin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'School Admin Maker',
                'email' => 'maker@lock.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $schoolAdmin->assignRole('school_admin');

            $principal = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Principal Checker',
                'email' => 'checker@lock.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $principal->assignRole('principal');

            /** @var AcademicSessionService $sessionService */
            $sessionService = app(AcademicSessionService::class);
            $session = $sessionService->createSession([
                'session_code' => '2026-27',
                'name' => 'Session 2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);

            $unit1 = AcademicUnit::query()->create([
                'unit_type' => 'class',
                'code' => 'CLS-1',
                'name' => 'Class 1',
                'display_order' => 1,
            ]);
            $unit2 = AcademicUnit::query()->create([
                'unit_type' => 'class',
                'code' => 'CLS-2',
                'name' => 'Class 2',
                'display_order' => 2,
            ]);

            /** @var LockAcademicPeriodAction $lockAction */
            $lockAction = app(LockAcademicPeriodAction::class);
            $lock = $lockAction->execute(
                sessionId: (int) $session->id,
                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            );

            expect($session->fresh()?->is_locked)->toBeTrue();
            expect($lock->is_active)->toBeTrue();

            // Safeguard #1: Duplicate active lock for same tuple is rejected
            expect(fn () => $lockAction->execute(
                sessionId: (int) $session->id,
                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            ))->toThrow(DuplicateActivePeriodLockException::class);

            // Direct mutation & deletion blocked on locked period
            expect($schoolAdmin->can('update', $lock))->toBeFalse();
            expect($principal->can('delete', $lock))->toBeFalse();

            expect(fn () => $sessionService->saveTerm($session, [
                'name' => 'Late Term',
                'term_type' => 'term',
                'display_order' => 1,
                'starts_on' => '2026-04-01',
                'ends_on' => '2026-09-30',
            ]))->toThrow(PeriodLockedException::class);

            expect(fn () => app(SectionService::class)->save([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit1->id,
                'name' => 'A',
            ]))->toThrow(PeriodLockedException::class);

            expect(fn () => app(PromotionRuleService::class)->save([
                'academic_session_id' => $session->id,
                'from_academic_unit_id' => $unit1->id,
                'to_academic_unit_id' => $unit2->id,
            ]))->toThrow(PeriodLockedException::class);

            expect(fn () => app(AcademicCalendarService::class)->saveEvent([
                'academic_session_id' => $session->id,
                'campus_id' => $campus->id,
                'title' => 'Locked Event',
                'event_type' => 'holiday',
                'starts_on' => '2026-08-15',
                'ends_on' => '2026-08-15',
            ]))->toThrow(PeriodLockedException::class);

            // Maker submits unlock request
            /** @var RequestAcademicPeriodUnlockAction $requestUnlockAction */
            $requestUnlockAction = app(RequestAcademicPeriodUnlockAction::class);
            $approvalId = $requestUnlockAction->execute(
                lock: $lock,
                makerUserId: (int) $schoolAdmin->id,
                makerReason: 'Need to add newly approved Section C for Class 1',
            );

            $approvalRequest = ApprovalRequest::query()->findOrFail($approvalId);

            /** @var ApprovalService $approvalService */
            $approvalService = app(ApprovalService::class);

            // Self-approval blocked
            expect(fn () => $approvalService->approve($approvalRequest, $schoolAdmin, 'Self-approve test'))
                ->toThrow(SelfApprovalException::class);

            // Distinct Checker approves -> triggers UnlockAcademicPeriodApprovalHandler atomically
            $approvalService->approve($approvalRequest, $principal, 'Approved for Section C setup');

            $lock->refresh();
            expect($lock->is_active)->toBeFalse();
            expect($lock->unlocked_by_user_id)->toBe($principal->id);
            expect($lock->unlock_approval_request_id)->toBe($approvalRequest->id);
            expect($session->fresh()?->is_locked)->toBeFalse();

            // Period is now unlocked for writes
            $section = app(SectionService::class)->save([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit1->id,
                'name' => 'C',
            ]);
            expect($section->name)->toBe('C');

            // Re-locking same tuple after unlock is permitted
            $relock = $lockAction->execute(
                sessionId: (int) $session->id,
                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            );
            expect($relock->id)->not->toBe($lock->id);
            expect($relock->is_active)->toBeTrue();

            expect(app(AcademicLockService::class)->isLocked((int) $session->id, AcademicPeriodLock::SCOPE_MARKS, (int) $campus->id))->toBeTrue();

            // Verify SHA-256 audit chain integrity across lock/submit/approve/unlock/relock
            expect(AuditLog::query()->where('event_type', 'academic_period_locked')->count())->toBe(2);
            expect(AuditLog::query()->where('event_type', 'academic_period_unlocked')->count())->toBe(1);
            $verification = app(AuditVerificationService::class)->verifyActiveTenant();
            expect($verification['valid'])->toBeTrue();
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
