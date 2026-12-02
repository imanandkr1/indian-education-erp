<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Actions;

use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\TimetableAttendance\Events\AttendanceBatchSynced;
use App\Modules\TimetableAttendance\Exceptions\AttendanceSessionLockedException;
use App\Modules\TimetableAttendance\Exceptions\OfflineSyncConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\OfflineSyncBatch;
use App\Modules\TimetableAttendance\Services\AttendanceQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Idempotent Offline Attendance PWA Sync Engine implementing Server-Wins Conflict Resolution.
 *
 * Safeguard #3:
 *  - Hashes recursively key-sorted canonical JSON so retry key-order variations never cause false 409s.
 *  - Enforces `offline_sync_batches.user_id === $actorUserId` on client_sync_id reuse.
 *  - Restricts teachers (`restrictToAssignedScope`) to their assigned sections/slots per date.
 */
class SyncOfflineAttendanceAction
{
    public function __construct(
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly AttendanceQueryService $attendanceQueryService,
        private readonly MarkAttendanceAction $markAttendanceAction,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  list<array{
     *     local_batch_key: string,
     *     section_id: int,
     *     attendance_date: string,
     *     attendance_mode: string,
     *     timetable_slot_id: int|null,
     *     records: list<array{student_enrollment_id: int, status: string, remarks?: string|null}>
     * }>  $batches
     * @return array{
     *     client_sync_id: string,
     *     sync_outcome: string,
     *     accepted: list<string>,
     *     already_synced: list<string>,
     *     rejected_conflicts: list<array<string, mixed>>
     * }
     *
     * @throws OfflineSyncConflictException|InvalidArgumentException
     */
    public function execute(
        string $clientSyncId,
        int $campusId,
        array $batches,
        int $actorUserId,
        ?string $actorRole = null,
        bool $restrictToAssignedScope = false,
    ): array {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $clientSyncId) !== 1) {
            throw new InvalidArgumentException("Invalid client_sync_id UUID [{$clientSyncId}].");
        }

        $canonicalSyncId = strtolower($clientSyncId);

        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or invalid.");
        }

        if ($batches === []) {
            throw new InvalidArgumentException('At least one offline attendance batch is required.');
        }

        // Pre-verify teacher assignment scope when caller holds teacher-only privileges (Safeguard #3)
        if ($restrictToAssignedScope) {
            foreach ($batches as $batchInput) {
                $sectionId = (int) $batchInput['section_id'];
                $slotId = isset($batchInput['timetable_slot_id']) ? (int) $batchInput['timetable_slot_id'] : null;
                $dateStr = CarbonImmutable::parse((string) $batchInput['attendance_date'])->toDateString();
                $sectionSummary = $this->academicLookupService->findSectionWithUnit($sectionId);

                if ($sectionSummary === null || $sectionSummary['campus_id'] !== $campusId) {
                    throw new OfflineSyncConflictException(
                        "Section [{$sectionId}] is outside campus [{$campusId}] scope.",
                        'TEACHER_SECTION_UNAUTHORIZED',
                    );
                }

                $scope = $this->attendanceQueryService->teacherAssignedScope(
                    userId: $actorUserId,
                    sessionId: $sectionSummary['academic_session_id'],
                    forDate: $dateStr,
                );

                if (!in_array($sectionId, $scope['section_ids'], true)) {
                    throw new OfflineSyncConflictException(
                        "Teacher is not assigned to section [{$sectionId}] on [{$dateStr}].",
                        'TEACHER_SECTION_UNAUTHORIZED',
                    );
                }

                if ($slotId !== null && !in_array($slotId, $scope['slot_ids'], true)) {
                    throw new OfflineSyncConflictException(
                        "Teacher is not assigned to TimetableSlot [{$slotId}] on [{$dateStr}].",
                        'TEACHER_SLOT_UNAUTHORIZED',
                    );
                }
            }
        }

        $canonicalPayload = $this->canonicalize([
            'client_sync_id' => $canonicalSyncId,
            'campus_id' => $campusId,
            'batches' => $batches,
        ]);
        $payloadHash = hash('sha256', (string) json_encode($canonicalPayload, JSON_THROW_ON_ERROR));

        $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'default';
        $lockName = substr('ierp_sync_'.hash('sha256', "{$tenantKey}|{$canonicalSyncId}"), 0, 60);
        $conn = DB::connection('tenant');
        $lockRow = $conn->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if ((int) ($lockRow->acquired ?? 0) !== 1) {
            throw new RuntimeException('Could not acquire offline sync lock.');
        }

        try {
            /** @var OfflineSyncBatch|null $existing */
            $existing = OfflineSyncBatch::query()->where('client_sync_id', $canonicalSyncId)->first();
            if ($existing !== null) {
                if ((int) $existing->user_id !== $actorUserId) {
                    throw new OfflineSyncConflictException(
                        'Duplicate client_sync_id belongs to another user.',
                        'SYNC_KEY_OWNERSHIP_CONFLICT',
                    );
                }

                if (!hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new OfflineSyncConflictException(
                        "client_sync_id [{$canonicalSyncId}] was previously used with a different payload.",
                        'DUPLICATE_UUID_PAYLOAD_MISMATCH',
                    );
                }

                /** @var list<array<string, mixed>> $storedConflicts */
                $storedConflicts = is_array($existing->conflict_details_json) ? array_values($existing->conflict_details_json) : [];
                $alreadySynced = array_map(
                    static fn (array $b): string => (string) $b['local_batch_key'],
                    $batches,
                );

                return [
                    'client_sync_id' => $canonicalSyncId,
                    'sync_outcome' => 'already_synced',
                    'accepted' => [],
                    'already_synced' => $alreadySynced,
                    'rejected_conflicts' => $storedConflicts,
                ];
            }

            $accepted = [];
            $rejectedConflicts = [];

            foreach ($batches as $batchInput) {
                $localKey = (string) $batchInput['local_batch_key'];
                $sectionId = (int) $batchInput['section_id'];
                $dateStr = CarbonImmutable::parse((string) $batchInput['attendance_date'])->toDateString();
                $mode = (string) $batchInput['attendance_mode'];
                $slotId = isset($batchInput['timetable_slot_id']) ? (int) $batchInput['timetable_slot_id'] : null;

                try {
                    $this->markAttendanceAction->markStudentRegister(
                        campusId: $campusId,
                        sectionId: $sectionId,
                        attendanceDate: $dateStr,
                        attendanceMode: $mode,
                        timetableSlotId: $slotId,
                        records: $batchInput['records'],
                        actorUserId: $actorUserId,
                        actorRole: $actorRole,
                        finalizeImmediately: false,
                    );

                    $accepted[] = $localKey;
                } catch (AttendanceSessionLockedException $e) {
                    $serverSess = AttendanceSession::query()
                        ->where('section_id', $sectionId)
                        ->whereDate('attendance_date', $dateStr)
                        ->where('attendance_mode', $mode)
                        ->where('slot_scope_id', $slotId ?? 0)
                        ->first();

                    $rejectedConflicts[] = [
                        'local_batch_key' => $localKey,
                        'section_id' => $sectionId,
                        'attendance_session_id' => $serverSess !== null ? (int) $serverSess->id : null,
                        'attendance_date' => $dateStr,
                        'reason_code' => 'SERVER_SESSION_FINALIZED',
                        'message' => $e->getMessage(),
                        'server_finalized_at' => $serverSess?->finalized_at?->toIso8601ZuluString(),
                    ];
                } catch (PeriodLockedException $e) {
                    $rejectedConflicts[] = [
                        'local_batch_key' => $localKey,
                        'section_id' => $sectionId,
                        'attendance_session_id' => null,
                        'attendance_date' => $dateStr,
                        'reason_code' => 'ACADEMIC_PERIOD_LOCKED',
                        'message' => $e->getMessage(),
                        'server_finalized_at' => null,
                    ];
                } catch (InvalidArgumentException $e) {
                    $rejectedConflicts[] = [
                        'local_batch_key' => $localKey,
                        'section_id' => $sectionId,
                        'attendance_session_id' => null,
                        'attendance_date' => $dateStr,
                        'reason_code' => 'VALIDATION_REJECTED',
                        'message' => $e->getMessage(),
                        'server_finalized_at' => null,
                    ];
                }
            }

            /** @var OfflineSyncBatch $syncRecord */
            $syncRecord = OfflineSyncBatch::query()->create([
                'client_sync_id' => $canonicalSyncId,
                'user_id' => $actorUserId,
                'campus_id' => $campusId,
                'payload_hash' => $payloadHash,
                'accepted_count' => count($accepted),
                'rejected_count' => count($rejectedConflicts),
                'conflict_details_json' => $rejectedConflicts !== [] ? $rejectedConflicts : null,
                'synced_at' => now(),
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'offline_attendance_batch_synced',
                payload: [
                    'offline_sync_batch_id' => (int) $syncRecord->id,
                    'client_sync_id' => $canonicalSyncId,
                    'accepted_count' => count($accepted),
                    'rejected_count' => count($rejectedConflicts),
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: OfflineSyncBatch::class,
                auditableId: (int) $syncRecord->id,
            );

            event(new AttendanceBatchSynced(
                offlineSyncBatchId: (int) $syncRecord->id,
                clientSyncId: $canonicalSyncId,
                userId: $actorUserId,
                campusId: $campusId,
                acceptedCount: count($accepted),
                rejectedCount: count($rejectedConflicts),
            ));

            $outcome = match (true) {
                $rejectedConflicts === [] => 'synced',
                $accepted !== [] => 'partial_conflict',
                default => 'conflict',
            };

            return [
                'client_sync_id' => $canonicalSyncId,
                'sync_outcome' => $outcome,
                'accepted' => $accepted,
                'already_synced' => [],
                'rejected_conflicts' => $rejectedConflicts,
            ];
        } finally {
            $conn->selectOne('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->canonicalize($v);
        }

        return $value;
    }
}
