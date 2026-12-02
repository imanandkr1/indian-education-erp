<?php

declare(strict_types=1);

namespace App\Modules\Student\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Student\Exceptions\InvalidStudentImportException;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use Generator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;

/**
 * Streaming OpenSpout Student Excel/CSV Importer + Security Guards.
 *
 * Security (docs/09-security-architecture.md §4, Safeguard #3):
 *  - Validates extension, max size (15 MB), and magic bytes before parsing.
 *  - Rejects any column header matching raw Aadhaar (`aadhaar*` / `aadhar*` / `uidai*`).
 *  - Detects & neutralizes dangerous Excel/CSV formula prefixes (`=`, `+`, `-`, `@`, `\t`, `\r`).
 *  - Streams files strictly from/to `tenant_s3` without exhausting memory.
 */
class StudentImportService
{
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const CHUNK_SIZE = 100;

    /**
     * @var list<string>
     */
    public const REQUIRED_HEADERS = [
        'admission_number',
        'sr_number',
        'full_name',
        'date_of_birth',
        'gender',
        'academic_unit_code',
        'section_name',
        'guardian_name',
        'guardian_phone',
    ];

    public function __construct(
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
    ) {}

    public function createBatchFromUpload(
        int $campusId,
        int $academicSessionId,
        int $actorUserId,
        string $originalFilename,
        string $contents,
    ): StudentImportBatch {
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidStudentImportException("Target campus [{$campusId}] is inactive or invalid.");
        }

        if ($this->academicLookupService->findSessionSummary($academicSessionId) === null) {
            throw new InvalidStudentImportException("AcademicSession [{$academicSessionId}] does not exist.");
        }

        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            throw new InvalidStudentImportException("Unsupported import extension [.{$ext}]. Only .xlsx and .csv files are accepted.");
        }

        $bytes = strlen($contents);
        if ($bytes === 0 || $bytes > self::MAX_BYTES) {
            throw new InvalidStudentImportException('Import file must be non-empty and under 15 MB.');
        }

        $this->assertMagicBytesSafe($ext, $contents);

        $relativePath = sprintf('imports/students/%s.%s', Str::uuid()->toString(), $ext);
        Storage::disk('tenant_s3')->put($relativePath, $contents, ['visibility' => 'private']);

        /** @var StudentImportBatch */
        return StudentImportBatch::query()->create([
            'campus_id' => $campusId,
            'academic_session_id' => $academicSessionId,
            'uploaded_by_user_id' => $actorUserId,
            'original_filename' => mb_substr(basename($originalFilename), 0, 180),
            's3_path' => $relativePath,
            'status' => 'dry_run_pending',
        ]);
    }

    /**
     * Stream associative rows (`rowNumber => [header => value]`) via OpenSpout.
     *
     * @return Generator<int, array<string, string>>
     */
    public function streamRows(string $s3Path, string $originalFilename): Generator
    {
        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            throw new InvalidStudentImportException("Unsupported import extension [.{$ext}].");
        }

        $contents = Storage::disk('tenant_s3')->get($s3Path);
        if (!is_string($contents) || $contents === '') {
            throw new InvalidStudentImportException('Import file could not be read from private tenant storage.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'ierp_imp_');
        if ($tmpFile === false) {
            throw new InvalidStudentImportException('Could not allocate temporary file for streaming import.');
        }

        $tmpWithExt = $tmpFile.'.'.$ext;
        @unlink($tmpFile);
        file_put_contents($tmpWithExt, $contents);

        $reader = $ext === 'xlsx' ? new XlsxReader : new CsvReader;

        try {
            $reader->open($tmpWithExt);

            /** @var list<string>|null $headers */
            $headers = null;
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                    $cells = array_map(
                        static fn (mixed $v): string => trim(is_scalar($v) ? (string) $v : ''),
                        $row->toArray()
                    );

                    if ($headers === null) {
                        $headers = array_map(
                            static fn (string $h): string => strtolower(trim($h)),
                            $cells
                        );
                        $this->assertHeadersValid($headers);

                        continue;
                    }

                    // Skip completely blank trailing rows cleanly
                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $assoc = [];
                    foreach ($headers as $colIdx => $headerName) {
                        if ($headerName === '') {
                            continue;
                        }
                        $assoc[$headerName] = $cells[$colIdx] ?? '';
                    }

                    yield (int) $rowIndex => $assoc;
                }

                break; // First sheet only
            }

            if ($headers === null) {
                throw new InvalidStudentImportException('Uploaded file has no header row.');
            }
        } finally {
            $reader->close();
            @unlink($tmpWithExt);
        }
    }

    public function hasFormulaInjection(string $value): bool
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1;
    }

    public function neutralizeCsvCell(string $value): string
    {
        return $this->hasFormulaInjection($value) ? "'".$value : $value;
    }

    /**
     * @param  list<array{row_number: int, column_name: string|null, error_code: string, error_message: string}>  $errors
     */
    public function storeErrorReportCsv(StudentImportBatch $batch, array $errors): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ierp_err_');
        if ($tmpFile === false) {
            throw new InvalidStudentImportException('Could not allocate temporary file for error CSV.');
        }

        $writer = new CsvWriter;
        try {
            $writer->openToFile($tmpFile);
            $writer->addRow(Row::fromValues(['row_number', 'column_name', 'error_code', 'error_message']));

            foreach ($errors as $error) {
                $writer->addRow(Row::fromValues([
                    (string) $error['row_number'],
                    $this->neutralizeCsvCell((string) ($error['column_name'] ?? '')),
                    $this->neutralizeCsvCell($error['error_code']),
                    $this->neutralizeCsvCell($error['error_message']),
                ]));
            }
        } finally {
            $writer->close();
        }

        $relativePath = sprintf('imports/students/errors_batch_%d.csv', $batch->id);
        Storage::disk('tenant_s3')->put($relativePath, (string) file_get_contents($tmpFile), ['visibility' => 'private']);
        @unlink($tmpFile);

        return $relativePath;
    }

    private function assertMagicBytesSafe(string $ext, string $contents): void
    {
        if ($ext === 'xlsx') {
            if (!str_starts_with($contents, "PK\x03\x04")) {
                throw new InvalidStudentImportException('Invalid XLSX file signature (magic bytes mismatch).');
            }

            return;
        }

        if (str_contains($contents, "\x00") || str_starts_with($contents, "PK\x03\x04")) {
            throw new InvalidStudentImportException('Invalid CSV payload (binary bytes detected).');
        }
    }

    /**
     * @param  list<string>  $headers
     */
    private function assertHeadersValid(array $headers): void
    {
        foreach ($headers as $header) {
            if ($header !== '' && preg_match('/aadhaa?r|uidai/i', $header) === 1) {
                throw new InvalidStudentImportException(
                    "Prohibited Aadhaar column [{$header}] detected. Raw Aadhaar storage is strictly forbidden (ADR-004)."
                );
            }
        }

        $missing = array_diff(self::REQUIRED_HEADERS, $headers);
        if ($missing !== []) {
            throw new InvalidStudentImportException(
                'Missing required import columns: '.implode(', ', $missing)
            );
        }
    }
}
