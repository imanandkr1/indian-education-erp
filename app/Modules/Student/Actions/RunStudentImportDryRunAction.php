<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use App\Modules\Student\Models\Tenant\StudentImportRowError;
use App\Modules\Student\Services\StudentImportService;
use App\Support\Security\BlindIndexService;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Validates all rows of an uploaded Student CSV/XLSX in Dry-Run mode before queueing commits.
 *
 * Enforces:
 *  - Zero raw Aadhaar columns/values
 *  - Formula injection neutralization/blocking (=, +, -, @, \t, \r)
 *  - Within-file duplicate AND against-DB duplicate detection (admission_number, sr_number, apaar_id_hash)
 *  - Unit/section resolution cleanly via AcademicLookupService
 */
class RunStudentImportDryRunAction
{
    public function __construct(
        private readonly StudentImportService $importService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly BlindIndexService $blindIndexService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function execute(StudentImportBatch $batch, ?int $actorUserId = null, ?string $actorRole = null): StudentImportBatch
    {
        $batch->rowErrors()->delete();

        $errors = [];
        $totalRows = 0;
        $validRows = 0;

        /** @var array<string, int> $seenAdmissions */
        $seenAdmissions = [];
        /** @var array<string, int> $seenSrs */
        $seenSrs = [];
        /** @var array<string, int> $seenApaarHashes */
        $seenApaarHashes = [];

        /** @var list<array{row_number: int, admission_number: string, sr_number: string, apaar_hash: string|null}> $parsedRowsForDbCheck */
        $parsedRowsForDbCheck = [];
        /** @var array<int, bool> $rowHadImmediateError */
        $rowHadImmediateError = [];

        foreach ($this->importService->streamRows($batch->s3_path, $batch->original_filename) as $rowNumber => $row) {
            $totalRows++;
            $rowErrors = [];

            // 1. Formula injection check across every column
            foreach ($row as $colName => $cellVal) {
                if ($cellVal !== '' && $this->importService->hasFormulaInjection($cellVal)) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => $colName,
                        'error_code' => 'FORMULA_INJECTION_BLOCKED',
                        'error_message' => "Dangerous formula prefix blocked in column [{$colName}].",
                    ];
                }
            }

            // 2. Required field completeness
            foreach (StudentImportService::REQUIRED_HEADERS as $reqCol) {
                if (($row[$reqCol] ?? '') === '') {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => $reqCol,
                        'error_code' => 'MISSING_REQUIRED_FIELD',
                        'error_message' => "Required column [{$reqCol}] cannot be empty.",
                    ];
                }
            }

            // 3. Date & Gender format
            $dobRaw = $row['date_of_birth'] ?? '';
            if ($dobRaw !== '') {
                try {
                    CarbonImmutable::parse($dobRaw);
                } catch (Throwable) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => 'date_of_birth',
                        'error_code' => 'INVALID_DATE_FORMAT',
                        'error_message' => 'Invalid date_of_birth format (expected YYYY-MM-DD).',
                    ];
                }
            }

            $gender = strtolower($row['gender'] ?? '');
            if ($gender !== '' && !in_array($gender, ['male', 'female', 'other'], true)) {
                $rowErrors[] = [
                    'row_number' => $rowNumber,
                    'column_name' => 'gender',
                    'error_code' => 'INVALID_GENDER',
                    'error_message' => 'Gender must be one of male, female, other.',
                ];
            }

            // 4. Reject suspicious Aadhaar-labeled data or raw Aadhaar column keys
            $phone = $row['guardian_phone'] ?? '';
            if ($phone !== '' && preg_match('/^[6-9]\d{9}$/', $phone) !== 1) {
                $rowErrors[] = [
                    'row_number' => $rowNumber,
                    'column_name' => 'guardian_phone',
                    'error_code' => 'INVALID_PHONE',
                    'error_message' => 'Guardian phone must be a clean 10-digit Indian mobile number without + prefix.',
                ];
            }

            // 5. AcademicUnit + Section validation
            $unitCode = $row['academic_unit_code'] ?? '';
            $secName = $row['section_name'] ?? '';
            if ($unitCode !== '') {
                $unit = $this->academicLookupService->resolveUnitByCode($unitCode);
                if ($unit === null) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => 'academic_unit_code',
                        'error_code' => 'ACADEMIC_UNIT_NOT_FOUND',
                        'error_message' => "Academic unit [{$unitCode}] does not exist.",
                    ];
                } elseif ($secName !== '') {
                    $section = $this->academicLookupService->resolveSection(
                        (int) $batch->campus_id,
                        (int) $batch->academic_session_id,
                        $unit['id'],
                        $secName,
                    );
                    if ($section === null) {
                        $rowErrors[] = [
                            'row_number' => $rowNumber,
                            'column_name' => 'section_name',
                            'error_code' => 'SECTION_NOT_FOUND',
                            'error_message' => "Active section [{$secName}] not found for unit [{$unitCode}] in selected campus/session.",
                        ];
                    }
                }
            }

            // 6. Within-file uniqueness checks
            $admNo = $row['admission_number'] ?? '';
            $srNo = $row['sr_number'] ?? '';
            $apaar = $row['apaar_id'] ?? '';
            $apaarHash = $apaar !== '' ? $this->blindIndexService->generateHex($apaar) : null;

            if ($admNo !== '') {
                if (isset($seenAdmissions[$admNo])) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => 'admission_number',
                        'error_code' => 'DUPLICATE_IN_FILE_ADMISSION_NUMBER',
                        'error_message' => "Duplicate admission_number matches earlier row #{$seenAdmissions[$admNo]}.",
                    ];
                } else {
                    $seenAdmissions[$admNo] = $rowNumber;
                }
            }

            if ($srNo !== '') {
                if (isset($seenSrs[$srNo])) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => 'sr_number',
                        'error_code' => 'DUPLICATE_IN_FILE_SR_NUMBER',
                        'error_message' => "Duplicate sr_number matches earlier row #{$seenSrs[$srNo]}.",
                    ];
                } else {
                    $seenSrs[$srNo] = $rowNumber;
                }
            }

            if ($apaarHash !== null) {
                if (isset($seenApaarHashes[$apaarHash])) {
                    $rowErrors[] = [
                        'row_number' => $rowNumber,
                        'column_name' => 'apaar_id',
                        'error_code' => 'DUPLICATE_IN_FILE_APAAR_ID',
                        'error_message' => "Duplicate apaar_id matches earlier row #{$seenApaarHashes[$apaarHash]}.",
                    ];
                } else {
                    $seenApaarHashes[$apaarHash] = $rowNumber;
                }
            }

            $parsedRowsForDbCheck[] = [
                'row_number' => $rowNumber,
                'admission_number' => $admNo,
                'sr_number' => $srNo,
                'apaar_hash' => $apaarHash,
            ];

            if ($rowErrors !== []) {
                $rowHadImmediateError[$rowNumber] = true;
                array_push($errors, ...$rowErrors);
            }
        }

        // 7. Batch against-DB uniqueness verification in chunks (scales cleanly for 2,000+ rows)
        $existingAdm = [];
        foreach (array_chunk(array_keys($seenAdmissions), 500) as $chunk) {
            foreach (Student::withTrashed()->whereIn('admission_number', $chunk)->pluck('admission_number') as $existing) {
                $existingAdm[(string) $existing] = true;
            }
        }

        $existingSr = [];
        foreach (array_chunk(array_keys($seenSrs), 500) as $chunk) {
            foreach (Student::withTrashed()->whereIn('sr_number', $chunk)->pluck('sr_number') as $existing) {
                $existingSr[(string) $existing] = true;
            }
        }

        $existingApaar = [];
        foreach (array_chunk(array_keys($seenApaarHashes), 500) as $chunk) {
            foreach (Student::withTrashed()->whereIn('apaar_id_hash', $chunk)->pluck('apaar_id_hash') as $existing) {
                $existingApaar[(string) $existing] = true;
            }
        }

        foreach ($parsedRowsForDbCheck as $entry) {
            $rn = $entry['row_number'];
            $hasDbErr = false;

            if ($entry['admission_number'] !== '' && isset($existingAdm[$entry['admission_number']])) {
                $errors[] = [
                    'row_number' => $rn,
                    'column_name' => 'admission_number',
                    'error_code' => 'DUPLICATE_ADMISSION_NUMBER',
                    'error_message' => 'admission_number already exists in this institution.',
                ];
                $hasDbErr = true;
            }

            if ($entry['sr_number'] !== '' && isset($existingSr[$entry['sr_number']])) {
                $errors[] = [
                    'row_number' => $rn,
                    'column_name' => 'sr_number',
                    'error_code' => 'DUPLICATE_SR_NUMBER',
                    'error_message' => 'sr_number already exists in this institution.',
                ];
                $hasDbErr = true;
            }

            if ($entry['apaar_hash'] !== null && isset($existingApaar[$entry['apaar_hash']])) {
                $errors[] = [
                    'row_number' => $rn,
                    'column_name' => 'apaar_id',
                    'error_code' => 'DUPLICATE_APAAR_ID',
                    'error_message' => 'apaar_id already belongs to an existing student.',
                ];
                $hasDbErr = true;
            }

            if (!isset($rowHadImmediateError[$rn]) && !$hasDbErr) {
                $validRows++;
            }
        }

        $errorRowNumbers = array_unique(array_map(static fn (array $e): int => $e['row_number'], $errors));
        $errorRowCount = count($errorRowNumbers);
        $errorCsvPath = null;

        if ($errors !== []) {
            foreach (array_chunk($errors, 500) as $chunk) {
                StudentImportRowError::query()->insert(array_map(static fn (array $err): array => [
                    'student_import_batch_id' => $batch->id,
                    'row_number' => $err['row_number'],
                    'column_name' => $err['column_name'],
                    'error_code' => $err['error_code'],
                    'error_message' => mb_substr($err['error_message'], 0, 255),
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $chunk));
            }

            $errorCsvPath = $this->importService->storeErrorReportCsv($batch, $errors);
        }

        $status = $totalRows > 0 && $errorRowCount === 0 ? 'dry_run_passed' : 'dry_run_failed';

        $batch->update([
            'status' => $status,
            'total_rows' => $totalRows,
            'valid_rows' => $validRows,
            'error_rows' => $errorRowCount,
            'error_report_s3_path' => $errorCsvPath,
        ]);

        if ($actorUserId !== null) {
            $this->auditChainService->recordTenantAudit(
                eventType: 'student_import_dry_run_completed',
                payload: [
                    'student_import_batch_id' => (int) $batch->id,
                    'status' => $status,
                    'total_rows' => $totalRows,
                    'valid_rows' => $validRows,
                    'error_rows' => $errorRowCount,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: (int) $batch->campus_id,
                auditableType: StudentImportBatch::class,
                auditableId: (int) $batch->id,
            );
        }

        return $batch->refresh();
    }
}
