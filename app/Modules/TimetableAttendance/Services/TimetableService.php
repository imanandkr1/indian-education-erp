<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Services;

use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Platform\Services\TenantSettingService;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\TimetableAttendance\Exceptions\TimetableConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Manages clash-checked weekly TimetableSlots across Campus, AcademicSession,
 * Section, Subject, StaffMember, and Room/Venue.
 */
class TimetableService
{
    public function __construct(
        private readonly CampusQueryService $campusQueryService,
        private readonly TenantSettingService $tenantSettingService,
        private readonly AcademicLookupService $academicLookupService,
        private readonly AcademicLockService $lockService,
        private readonly StaffQueryService $staffQueryService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws TimetableConflictException|InvalidArgumentException
     */
    public function saveSlot(
        array $attributes,
        ?TimetableSlot $existing = null,
        ?int $actorUserId = null,
        ?string $actorRole = null,
    ): TimetableSlot {
        $campusId = (int) ($attributes['campus_id'] ?? ($existing !== null ? $existing->campus_id : 0));
        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or invalid.");
        }

        $sessionId = (int) ($attributes['academic_session_id'] ?? ($existing !== null ? $existing->academic_session_id : 0));
        $sectionId = (int) ($attributes['section_id'] ?? ($existing !== null ? $existing->section_id : 0));
        $subjectId = (int) ($attributes['subject_id'] ?? ($existing !== null ? $existing->subject_id : 0));
        $staffMemberId = (int) ($attributes['staff_member_id'] ?? ($existing !== null ? $existing->staff_member_id : 0));
        $dayOfWeek = (int) ($attributes['day_of_week'] ?? ($existing !== null ? $existing->day_of_week : 0));
        $periodNumber = (int) ($attributes['period_number'] ?? ($existing !== null ? $existing->period_number : 0));

        if ($dayOfWeek < 1 || $dayOfWeek > 7) {
            throw new InvalidArgumentException("day_of_week [{$dayOfWeek}] must be between 1 (Mon) and 7 (Sun).");
        }
        if ($periodNumber < 1 || $periodNumber > 20) {
            throw new InvalidArgumentException("period_number [{$periodNumber}] must be between 1 and 20.");
        }

        $section = $this->academicLookupService->findSectionWithUnit($sectionId);
        if ($section === null || $section['campus_id'] !== $campusId || $section['academic_session_id'] !== $sessionId) {
            throw new InvalidArgumentException("Section [{$sectionId}] does not belong to campus [{$campusId}] and session [{$sessionId}].");
        }

        if (!$this->academicLookupService->isSubjectActive($subjectId)) {
            throw new InvalidArgumentException("Subject [{$subjectId}] is inactive or does not exist.");
        }

        $staff = $this->staffQueryService->findSummary($staffMemberId);
        if ($staff === null || $staff['status'] !== 'active') {
            throw new InvalidArgumentException("StaffMember [{$staffMemberId}] is inactive or does not exist.");
        }

        $this->lockService->assertPeriodUnlocked($sessionId, 'session_all', $campusId);

        // Auto-populate starts_at / ends_at from campus Bell Schedule if omitted
        $startsAtRaw = $attributes['starts_at'] ?? ($existing !== null ? $existing->starts_at : null);
        $endsAtRaw = $attributes['ends_at'] ?? ($existing !== null ? $existing->ends_at : null);
        if (!is_string($startsAtRaw) || trim($startsAtRaw) === '' || !is_string($endsAtRaw) || trim($endsAtRaw) === '') {
            $bell = $this->tenantSettingService->bellSchedule($campusId);
            foreach ($bell['periods'] as $periodDef) {
                if ($periodDef['period_number'] === $periodNumber) {
                    $startsAtRaw = $periodDef['starts_at'];
                    $endsAtRaw = $periodDef['ends_at'];
                    break;
                }
            }
        }

        if (!is_string($startsAtRaw) || !is_string($endsAtRaw) || trim($startsAtRaw) === '' || trim($endsAtRaw) === '') {
            throw new InvalidArgumentException("starts_at and ends_at are required for period [{$periodNumber}].");
        }

        $startsAt = $this->normalizeTime($startsAtRaw);
        $endsAt = $this->normalizeTime($endsAtRaw);

        if ($endsAt <= $startsAt) {
            throw new TimetableConflictException("Slot ends_at [{$endsAt}] must be strictly after starts_at [{$startsAt}].");
        }

        $roomCode = isset($attributes['room_code']) && trim((string) $attributes['room_code']) !== ''
            ? trim((string) $attributes['room_code'])
            : ($attributes['room_code'] ?? ($existing !== null ? $existing->room_code : null));
        $normalizedRoom = is_string($roomCode) && trim($roomCode) !== '' ? trim($roomCode) : null;

        $tenantKey = tenancy()->initialized ? (string) tenant('id') : 'default';
        $lockName = substr('ierp_tt_'.hash('sha256', "{$tenantKey}|{$sessionId}|{$dayOfWeek}"), 0, 60);
        $conn = DB::connection('tenant');
        $lockRow = $conn->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
        if ((int) ($lockRow->acquired ?? 0) !== 1) {
            throw new RuntimeException('Could not acquire timetable lock.');
        }

        try {
            return $conn->transaction(function () use (
                $existing,
                $campusId,
                $sessionId,
                $sectionId,
                $subjectId,
                $staffMemberId,
                $dayOfWeek,
                $periodNumber,
                $startsAt,
                $endsAt,
                $normalizedRoom,
                $actorUserId,
                $actorRole,
            ): TimetableSlot {
                $daySlots = TimetableSlot::query()
                    ->where('academic_session_id', $sessionId)
                    ->where('day_of_week', $dayOfWeek)
                    ->when($existing !== null, static fn ($q) => $q->where('id', '!=', $existing->id))
                    ->lockForUpdate()
                    ->get();

                foreach ($daySlots as $other) {
                    $otherStart = $this->normalizeTime($other->starts_at);
                    $otherEnd = $this->normalizeTime($other->ends_at);
                    $timesOverlap = $otherStart < $endsAt && $otherEnd > $startsAt;

                    // 1. Section clash (same period_number OR overlapping time window)
                    if ((int) $other->section_id === $sectionId && ((int) $other->period_number === $periodNumber || $timesOverlap)) {
                        throw new TimetableConflictException(
                            "Section clash on day [{$dayOfWeek}]: section already has a slot in period {$other->period_number} ({$otherStart}-{$otherEnd})."
                        );
                    }

                    // 2. Teacher double-booking (across any campus/section in session)
                    if ((int) $other->staff_member_id === $staffMemberId && $timesOverlap) {
                        throw new TimetableConflictException(
                            "Teacher clash on day [{$dayOfWeek}]: teacher [{$staffMemberId}] is already scheduled {$otherStart}-{$otherEnd} in section [{$other->section_id}]."
                        );
                    }

                    // 3. Room / venue clash inside same campus
                    if (
                        $normalizedRoom !== null
                        && (int) $other->campus_id === $campusId
                        && $other->room_code !== null
                        && strcasecmp(trim($other->room_code), $normalizedRoom) === 0
                        && $timesOverlap
                    ) {
                        throw new TimetableConflictException(
                            "Room clash on day [{$dayOfWeek}]: room [{$normalizedRoom}] is already booked {$otherStart}-{$otherEnd}."
                        );
                    }
                }

                $payload = [
                    'campus_id' => $campusId,
                    'academic_session_id' => $sessionId,
                    'section_id' => $sectionId,
                    'subject_id' => $subjectId,
                    'staff_member_id' => $staffMemberId,
                    'day_of_week' => $dayOfWeek,
                    'period_number' => $periodNumber,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'room_code' => $normalizedRoom,
                ];

                if ($existing !== null) {
                    $existing->update($payload);
                    $slot = $existing->refresh();
                    $eventType = 'timetable_slot_updated';
                } else {
                    /** @var TimetableSlot $slot */
                    $slot = TimetableSlot::query()->create($payload);
                    $eventType = 'timetable_slot_created';
                }

                if ($actorUserId !== null) {
                    $this->auditChainService->recordTenantAudit(
                        eventType: $eventType,
                        payload: [
                            'timetable_slot_id' => (int) $slot->id,
                            'section_id' => $sectionId,
                            'subject_id' => $subjectId,
                            'staff_member_id' => $staffMemberId,
                            'day_of_week' => $dayOfWeek,
                            'period_number' => $periodNumber,
                        ],
                        actorUserId: $actorUserId,
                        actorRole: $actorRole,
                        campusId: $campusId,
                        auditableType: TimetableSlot::class,
                        auditableId: (int) $slot->id,
                    );
                }

                return $slot;
            });
        } finally {
            $conn->selectOne('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    public function normalizeTime(string $time): string
    {
        $trimmed = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m) !== 1) {
            throw new InvalidArgumentException("Invalid time format [{$time}]. Expected HH:MM or HH:MM:SS.");
        }

        $h = (int) $m[1];
        $min = (int) $m[2];
        $sec = isset($m[3]) ? (int) $m[3] : 0;

        if ($h > 23 || $min > 59 || $sec > 59) {
            throw new InvalidArgumentException("Invalid time value [{$time}].");
        }

        return sprintf('%02d:%02d:%02d', $h, $min, $sec);
    }
}
