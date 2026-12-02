<?php

declare(strict_types=1);

namespace App\Modules\Student\Jobs;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Chunked student import worker executed inside Bus::batch() with QueueTenancyBootstrapper
 * preserving exact Tenant DB context across queue retries.
 */
class ImportStudentChunkJob implements ShouldQueue
{
    use Batchable;
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<array<string, string>>  $rows
     */
    public function __construct(
        public readonly int $studentImportBatchId,
        public readonly array $rows,
    ) {}

    public function handle(
        AdmitStudentAction $admitStudentAction,
        AcademicLookupService $academicLookupService,
    ): void {
        if ($this->batch()?->cancelled()) {
            return;
        }

        /** @var StudentImportBatch $batch */
        $batch = StudentImportBatch::query()->findOrFail($this->studentImportBatchId);
        $imported = 0;

        foreach ($this->rows as $row) {
            $unit = $academicLookupService->resolveUnitByCode((string) ($row['academic_unit_code'] ?? ''));
            if ($unit === null) {
                continue;
            }

            $section = $academicLookupService->resolveSection(
                (int) $batch->campus_id,
                (int) $batch->academic_session_id,
                $unit['id'],
                (string) ($row['section_name'] ?? ''),
            );
            if ($section === null) {
                continue;
            }

            $admitStudentAction->execute([
                'campus_id' => (int) $batch->campus_id,
                'academic_session_id' => (int) $batch->academic_session_id,
                'academic_unit_id' => $unit['id'],
                'section_id' => $section['id'],
                'admission_number' => $row['admission_number'],
                'sr_number' => $row['sr_number'],
                'full_name' => $row['full_name'],
                'date_of_birth' => $row['date_of_birth'],
                'gender' => strtolower($row['gender']),
                'roll_number' => $row['roll_number'] ?? null,
                'apaar_id' => $row['apaar_id'] ?? null,
                'udise_pen' => $row['udise_pen'] ?? null,
                'social_category' => ($row['social_category'] ?? '') !== '' ? strtolower($row['social_category']) : null,
                'bpl_status' => ($row['bpl_status'] ?? '') !== '' ? filter_var($row['bpl_status'], FILTER_VALIDATE_BOOL) : null,
                'blood_group' => ($row['blood_group'] ?? '') !== '' ? $row['blood_group'] : null,
                'effective_join_on' => ($row['effective_join_on'] ?? '') !== '' ? $row['effective_join_on'] : now()->toDateString(),
                'guardian_name' => $row['guardian_name'],
                'guardian_phone' => $row['guardian_phone'],
                'guardian_email' => ($row['guardian_email'] ?? '') !== '' ? $row['guardian_email'] : null,
                'relationship' => ($row['relationship'] ?? '') !== '' ? strtolower($row['relationship']) : 'father',
            ], (int) $batch->uploaded_by_user_id);

            $imported++;
        }

        if ($imported > 0) {
            DB::connection('tenant')->transaction(function () use ($batch, $imported): void {
                /** @var StudentImportBatch|null $locked */
                $locked = StudentImportBatch::query()->whereKey($batch->id)->lockForUpdate()->first();
                if ($locked === null) {
                    return;
                }

                $newCount = (int) $locked->imported_rows + $imported;
                $updates = ['imported_rows' => $newCount];
                if ($locked->status === 'committing' && $newCount >= (int) $locked->valid_rows) {
                    $updates['status'] = 'completed';
                }

                $locked->update($updates);
            });
        }
    }
}
