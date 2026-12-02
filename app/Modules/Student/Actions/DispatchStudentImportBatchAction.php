<?php

declare(strict_types=1);

namespace App\Modules\Student\Actions;

use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Student\Exceptions\InvalidStudentImportException;
use App\Modules\Student\Jobs\ImportStudentChunkJob;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use App\Modules\Student\Services\StudentImportService;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;

/**
 * Dispatches chunked Bus::batch() worker jobs ONLY for dry_run_passed batches.
 */
class DispatchStudentImportBatchAction
{
    public function __construct(
        private readonly StudentImportService $importService,
        private readonly AuditChainService $auditChainService,
    ) {}

    public function execute(StudentImportBatch $batch, int $actorUserId, ?string $actorRole = null): Batch
    {
        if ($batch->status !== 'dry_run_passed' || $batch->error_rows > 0) {
            throw new InvalidStudentImportException(
                "Import batch [{$batch->id}] cannot be committed until dry-run passes with zero errors."
            );
        }

        $jobs = [];
        $chunk = [];

        foreach ($this->importService->streamRows($batch->s3_path, $batch->original_filename) as $row) {
            $chunk[] = $row;
            if (count($chunk) >= StudentImportService::CHUNK_SIZE) {
                $jobs[] = new ImportStudentChunkJob((int) $batch->id, $chunk);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $jobs[] = new ImportStudentChunkJob((int) $batch->id, $chunk);
        }

        $batch->update(['status' => 'committing', 'imported_rows' => 0]);

        $batchId = (int) $batch->id;
        $tenantId = tenancy()->initialized ? (string) tenant('id') : null;

        $busBatch = Bus::batch($jobs)
            ->name("student-import-{$batchId}")
            ->then(static function () use ($batchId, $tenantId): void {
                $initializedHere = false;
                if ($tenantId !== null && !tenancy()->initialized) {
                    tenancy()->initialize($tenantId);
                    $initializedHere = true;
                }

                try {
                    StudentImportBatch::query()->whereKey($batchId)->update(['status' => 'completed']);
                } finally {
                    if ($initializedHere && tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            })
            ->catch(static function () use ($batchId, $tenantId): void {
                $initializedHere = false;
                if ($tenantId !== null && !tenancy()->initialized) {
                    tenancy()->initialize($tenantId);
                    $initializedHere = true;
                }

                try {
                    StudentImportBatch::query()->whereKey($batchId)->update(['status' => 'failed']);
                } finally {
                    if ($initializedHere && tenancy()->initialized) {
                        tenancy()->end();
                    }
                }
            })
            ->dispatch();

        $batch->update(['bus_batch_id' => $busBatch->id]);

        $this->auditChainService->recordTenantAudit(
            eventType: 'student_import_batch_dispatched',
            payload: [
                'student_import_batch_id' => $batchId,
                'bus_batch_id' => $busBatch->id,
                'total_rows' => (int) $batch->total_rows,
            ],
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            campusId: (int) $batch->campus_id,
            auditableType: StudentImportBatch::class,
            auditableId: $batchId,
        );

        return $busBatch;
    }
}
