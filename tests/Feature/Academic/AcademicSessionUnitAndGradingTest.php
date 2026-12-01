<?php

declare(strict_types=1);

use App\Modules\Academic\Exceptions\CyclicAcademicUnitException;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\OverlappingGradingBandException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\GradingScale;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\GradingScaleService;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 6 Academic Session, AcademicUnit DAG & GradingScale Validation Tests.
 *
 * Run: php artisan test --filter=AcademicSessionUnitAndGradingTest
 */
function acad1Provision(string $prefix, array &$tenantIds, array &$dbs): Tenant
{
    $suffix = strtolower(Str::random(6));
    $dbName = "erp_{$prefix}_{$suffix}";
    /** @var CreateTenantWithDatabaseAction $provisioner */
    $provisioner = app(CreateTenantWithDatabaseAction::class);
    $tenant = $provisioner->execute([
        'name' => 'Academic Test '.$suffix,
        'slug' => "{$prefix}-{$suffix}",
        'domain' => "{$prefix}-{$suffix}.erp.test",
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
function acad1Cleanup(array $tenantIds, array $dbs): void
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

describe('Academic Sessions, Units DAG & Grading Scales', function () {

    it('manages custom AcademicSession dates, term overlap rules, atomic activation, AcademicUnit DAG cycles, and zero-float GradingScales', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = acad1Provision('ac1', $tenantIds, $dbs);
            tenancy()->initialize($tenant);

            $admin = User::query()->create([
                'name' => 'Admin',
                'email' => 'admin@ac1.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $admin->assignRole('school_admin');

            /** @var AcademicSessionService $sessionService */
            $sessionService = app(AcademicSessionService::class);

            // 1. Reject reversed session date range
            expect(fn () => $sessionService->createSession([
                'session_code' => 'BAD-DATES',
                'name' => 'Bad Session',
                'starts_on' => '2026-04-01',
                'ends_on' => '2026-03-31',
            ]))->toThrow(InvalidAcademicDateRangeException::class);

            // 2. Custom June-May & April-March sessions + atomic activation
            $juneSession = $sessionService->createSession([
                'session_code' => '2025-26',
                'name' => 'Session 2025-26 (June–May)',
                'starts_on' => '2025-06-01',
                'ends_on' => '2026-05-31',
                'is_current' => true,
            ]);
            $aprilSession = $sessionService->createSession([
                'session_code' => '2026-27',
                'name' => 'Session 2026-27 (April–March)',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => false,
            ]);

            $sessionService->activate($aprilSession, (int) $admin->id, 'school_admin');

            expect($juneSession->fresh()?->is_current)->toBeFalse();
            expect($aprilSession->fresh()?->is_current)->toBeTrue();
            expect(AuditLog::query()->where('event_type', 'academic_session_activated')->count())->toBe(1);

            // 3. Term containment & overlap rules
            $sessionService->saveTerm($aprilSession, [
                'name' => 'Term 1',
                'term_type' => 'term',
                'display_order' => 1,
                'starts_on' => '2026-04-01',
                'ends_on' => '2026-09-30',
            ]);

            expect(fn () => $sessionService->saveTerm($aprilSession, [
                'name' => 'Overlapping Term',
                'term_type' => 'term',
                'display_order' => 2,
                'starts_on' => '2026-09-15',
                'ends_on' => '2027-03-31',
            ]))->toThrow(InvalidAcademicDateRangeException::class);

            expect(fn () => $sessionService->saveTerm($aprilSession, [
                'name' => 'Out Of Bounds Term',
                'term_type' => 'term',
                'display_order' => 2,
                'starts_on' => '2026-10-01',
                'ends_on' => '2027-04-15',
            ]))->toThrow(InvalidAcademicDateRangeException::class);

            // Locked session cannot be activated
            /** @var AcademicLockService $lockService */
            $lockService = app(AcademicLockService::class);
            $lockService->lock((int) $juneSession->id, 'session_all', (int) $admin->id, 'school_admin');
            expect(fn () => $sessionService->activate($juneSession->fresh(), (int) $admin->id, 'school_admin'))
                ->toThrow(PeriodLockedException::class);

            // 4. Safeguard #2: AcademicUnit Parent Cycle Guard (self & indirect A -> B -> C -> A)
            /** @var AcademicUnitService $unitService */
            $unitService = app(AcademicUnitService::class);
            $progA = $unitService->create([
                'unit_type' => 'programme',
                'code' => 'BCA',
                'name' => 'BCA Programme',
                'display_order' => 1,
            ]);
            $sem1 = $unitService->create([
                'parent_unit_id' => $progA->id,
                'unit_type' => 'programme',
                'code' => 'BCA-SEM1',
                'name' => 'BCA Semester 1',
                'display_order' => 2,
            ]);
            $subSem = $unitService->create([
                'parent_unit_id' => $sem1->id,
                'unit_type' => 'programme',
                'code' => 'BCA-SEM1-A',
                'name' => 'BCA Sem 1 Track A',
                'display_order' => 3,
            ]);

            expect(fn () => $unitService->update($progA, ['parent_unit_id' => $progA->id]))
                ->toThrow(CyclicAcademicUnitException::class);
            expect(fn () => $progA->update(['parent_unit_id' => $subSem->id]))
                ->toThrow(CyclicAcademicUnitException::class);

            // 5. Safeguard #3: Zero-float GradingScale validation + atomic is_default per board
            $cbse = Board::query()->create(['code' => 'CBSE', 'name' => 'CBSE', 'board_type' => 'cbse']);
            $icse = Board::query()->create(['code' => 'ICSE', 'name' => 'ICSE', 'board_type' => 'icse']);

            /** @var GradingScaleService $gradingService */
            $gradingService = app(GradingScaleService::class);

            // Overlapping bands rejected
            expect(fn () => $gradingService->saveScaleWithBands(
                ['board_id' => $cbse->id, 'name' => 'Invalid Scale', 'scale_type' => 'percentage_grade', 'is_default' => true],
                [
                    ['min_percentage' => '90.00', 'max_percentage' => '100.00', 'grade_label' => 'A1'],
                    ['min_percentage' => '80.00', 'max_percentage' => '90.00', 'grade_label' => 'A2'],
                ],
            ))->toThrow(OverlappingGradingBandException::class);

            // >2 non-zero decimal digits rejected
            expect(fn () => $gradingService->parsePercentageToBasisPoints('90.995'))
                ->toThrow(InvalidArgumentException::class);

            $cbseScale1 = $gradingService->saveScaleWithBands(
                ['board_id' => $cbse->id, 'name' => 'CBSE Scale V1', 'scale_type' => 'percentage_grade', 'is_default' => true],
                [
                    ['min_percentage' => '91.00', 'max_percentage' => '100.00', 'grade_label' => 'A1', 'grade_point' => '10.00', 'is_passing' => true],
                    ['min_percentage' => '81.00', 'max_percentage' => '90.99', 'grade_label' => 'A2', 'grade_point' => '9.00', 'is_passing' => true],
                    ['min_percentage' => '33.00', 'max_percentage' => '80.99', 'grade_label' => 'B1', 'grade_point' => '8.00', 'is_passing' => true],
                    ['min_percentage' => '0.00', 'max_percentage' => '32.99', 'grade_label' => 'E1', 'grade_point' => '0.00', 'is_passing' => false],
                ],
            );

            $icseScale = $gradingService->saveScaleWithBands(
                ['board_id' => $icse->id, 'name' => 'ICSE Scale', 'scale_type' => 'percentage_grade', 'is_default' => true],
                [
                    ['min_percentage' => '35.00', 'max_percentage' => '100.00', 'grade_label' => 'PASS', 'is_passing' => true],
                    ['min_percentage' => '0.00', 'max_percentage' => '34.99', 'grade_label' => 'FAIL', 'is_passing' => false],
                ],
            );

            // Exact decimal boundary lookups
            expect($gradingService->resolveGradeForPercentage($cbseScale1, '90.99')?->grade_label)->toBe('A2');
            expect($gradingService->resolveGradeForPercentage($cbseScale1, '91.00')?->grade_label)->toBe('A1');
            expect($gradingService->resolveGradeForPercentage($cbseScale1, '32.99')?->grade_label)->toBe('E1');
            expect($gradingService->resolveGradeForPercentage($cbseScale1, '33.00')?->grade_label)->toBe('B1');

            // Second default CBSE scale must atomically unset first CBSE default without touching ICSE default
            $cbseScale2 = $gradingService->saveScaleWithBands(
                ['board_id' => $cbse->id, 'name' => 'CBSE Scale V2', 'scale_type' => 'percentage_grade', 'is_default' => true],
                [
                    ['min_percentage' => '0.00', 'max_percentage' => '100.00', 'grade_label' => 'G1', 'is_passing' => true],
                ],
            );

            expect($cbseScale1->fresh()?->is_default)->toBeFalse();
            expect($cbseScale2->fresh()?->is_default)->toBeTrue();
            expect($icseScale->fresh()?->is_default)->toBeTrue();
        } finally {
            acad1Cleanup($tenantIds, $dbs);
        }
    });
});
