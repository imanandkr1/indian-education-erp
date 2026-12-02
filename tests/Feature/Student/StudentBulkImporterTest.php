<?php

declare(strict_types=1);

use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Student\Actions\DispatchStudentImportBatchAction;
use App\Modules\Student\Actions\RunStudentImportDryRunAction;
use App\Modules\Student\Exceptions\InvalidStudentImportException;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Services\StudentImportService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Stage 7 Bulk Student Excel/CSV Importer, Within-File & DB Deduplication,
 * Formula Injection Defense, Zero Raw Aadhaar, and Bus::batch Execution Tests.
 *
 * Run: php artisan test --filter=StudentBulkImporterTest
 */
function impTestProvision(array &$tenantIds, array &$dbs): Tenant
{
    $suffix = strtolower(Str::random(6));
    $dbName = "erp_imp_{$suffix}";
    /** @var CreateTenantWithDatabaseAction $provisioner */
    $provisioner = app(CreateTenantWithDatabaseAction::class);
    $tenant = $provisioner->execute([
        'name' => 'Import Test '.$suffix,
        'slug' => 'imp-'.$suffix,
        'domain' => "imp-{$suffix}.erp.test",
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
function impTestCleanup(array $tenantIds, array $dbs): void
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

/**
 * @param  list<list<string>>  $rows
 */
function impBuildXlsxBytes(array $rows): string
{
    $tmpPath = tempnam(sys_get_temp_dir(), 'imp_').'.xlsx';
    $writer = new XlsxWriter;
    $writer->openToFile($tmpPath);
    foreach ($rows as $rowValues) {
        $writer->addRow(Row::fromValues($rowValues));
    }
    $writer->close();

    $bytes = (string) file_get_contents($tmpPath);
    @unlink($tmpPath);

    return $bytes;
}

describe('Student Bulk Importer (OpenSpout + Dry-Run + Security + Bus::batch)', function () {

    it('rejects raw Aadhaar columns, blocks formula injection, catches within-file & DB duplicates, and generates sanitized error CSV', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = impTestProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);
            Storage::fake('tenant_s3');

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();
            $admin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Admin',
                'email' => 'admin@imp.test',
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
                'code' => 'CLS-6',
                'name' => 'Class 6',
                'unit_type' => 'class',
                'display_order' => 6,
            ]);
            app(SectionService::class)->save([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'A',
            ]);

            /** @var StudentImportService $importService */
            $importService = app(StudentImportService::class);
            /** @var RunStudentImportDryRunAction $dryRun */
            $dryRun = app(RunStudentImportDryRunAction::class);

            // 1. Raw Aadhaar header rejected cleanly
            $aadhaarCsv = "admission_number,sr_number,full_name,date_of_birth,gender,academic_unit_code,section_name,guardian_name,guardian_phone,aadhaar_number\n"
                ."ADM-X1,SR-X1,Test Student,2015-05-01,male,CLS-6,A,Parent,9811111111,123456789012\n";
            $badHeaderBatch = $importService->createBatchFromUpload((int) $campus->id, (int) $session->id, (int) $admin->id, 'aadhaar.csv', $aadhaarCsv);

            expect(fn () => $dryRun->execute($badHeaderBatch, (int) $admin->id, 'school_admin'))
                ->toThrow(InvalidStudentImportException::class);

            // 2. Formula injection + within-file duplicate detected cleanly in dry run + cannot dispatch batch
            $badRowsCsv = implode("\n", [
                'admission_number,sr_number,full_name,date_of_birth,gender,academic_unit_code,section_name,guardian_name,guardian_phone',
                'ADM-101,SR-101,=CMD|calc,2015-01-01,male,CLS-6,A,Parent One,9811000011',
                'ADM-102,SR-102,Riya Sharma,2015-01-02,female,CLS-6,A,Parent Two,9811000012',
                'ADM-102,SR-103,Duplicate Within File,2015-01-03,male,CLS-6,A,Parent Three,9811000013',
            ]);

            $badBatch = $importService->createBatchFromUpload((int) $campus->id, (int) $session->id, (int) $admin->id, 'bad_rows.csv', $badRowsCsv);
            $evaluatedBad = $dryRun->execute($badBatch, (int) $admin->id, 'school_admin');

            expect($evaluatedBad->status)->toBe('dry_run_failed');
            expect($evaluatedBad->error_rows)->toBe(2);
            expect($evaluatedBad->error_report_s3_path)->not->toBeNull();
            Storage::disk('tenant_s3')->assertExists((string) $evaluatedBad->error_report_s3_path);

            expect(fn () => app(DispatchStudentImportBatchAction::class)->execute($evaluatedBad, (int) $admin->id, 'school_admin'))
                ->toThrow(InvalidStudentImportException::class);
        } finally {
            impTestCleanup($tenantIds, $dbs);
        }
    });

    it('streams valid .xlsx workbook via OpenSpout, passes dry-run, commits students & sibling guardians via Bus::batch, and blocks subsequent DB re-import duplicates', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenant = impTestProvision($tenantIds, $dbs);
            tenancy()->initialize($tenant);
            Storage::fake('tenant_s3');

            $campus = Campus::query()->where('is_primary', true)->firstOrFail();
            $admin = User::query()->create([
                'default_campus_id' => $campus->id,
                'name' => 'Admin',
                'email' => 'admin@xlsx.test',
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
                'code' => 'CLS-7',
                'name' => 'Class 7',
                'unit_type' => 'class',
                'display_order' => 7,
            ]);
            app(SectionService::class)->save([
                'campus_id' => $campus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'A',
            ]);

            $xlsxBytes = impBuildXlsxBytes([
                ['admission_number', 'sr_number', 'full_name', 'date_of_birth', 'gender', 'academic_unit_code', 'section_name', 'guardian_name', 'guardian_phone', 'apaar_id'],
                ['ADM-IMP-01', 'SR-IMP-01', 'Karan Singh', '2014-05-11', 'male', 'CLS-7', 'A', 'Harpreet Singh', '9877000011', '888811112222'],
                ['ADM-IMP-02', 'SR-IMP-02', 'Simran Singh', '2014-08-19', 'female', 'CLS-7', 'A', 'Harpreet Singh', '9877000011', '888811112223'],
            ]);

            /** @var StudentImportService $importService */
            $importService = app(StudentImportService::class);
            $batch = $importService->createBatchFromUpload((int) $campus->id, (int) $session->id, (int) $admin->id, 'roster.xlsx', $xlsxBytes);

            /** @var RunStudentImportDryRunAction $dryRun */
            $dryRun = app(RunStudentImportDryRunAction::class);
            $passedBatch = $dryRun->execute($batch, (int) $admin->id, 'school_admin');

            expect($passedBatch->status)->toBe('dry_run_passed');
            expect($passedBatch->valid_rows)->toBe(2);
            expect($passedBatch->error_rows)->toBe(0);

            app(DispatchStudentImportBatchAction::class)->execute($passedBatch, (int) $admin->id, 'school_admin');

            $finalBatch = $passedBatch->fresh();
            expect($finalBatch->status)->toBe('completed');
            expect($finalBatch->imported_rows)->toBe(2);
            expect(Student::query()->count())->toBe(2);
            expect(Guardian::query()->where('primary_phone', '9877000011')->firstOrFail()->students()->count())->toBe(2);

            // Re-uploading the exact same XLSX now detects against-DB duplicates cleanly!
            $dupBatch = $importService->createBatchFromUpload((int) $campus->id, (int) $session->id, (int) $admin->id, 'roster_dup.xlsx', $xlsxBytes);
            $evaluatedDup = $dryRun->execute($dupBatch, (int) $admin->id, 'school_admin');
            expect($evaluatedDup->status)->toBe('dry_run_failed');
            expect($evaluatedDup->error_rows)->toBe(2);
        } finally {
            impTestCleanup($tenantIds, $dbs);
        }
    });
});
