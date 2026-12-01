<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Events\AcademicPeriodLocked;
use App\Modules\Academic\Events\AcademicPeriodUnlocked;
use App\Modules\Academic\Exceptions\DuplicateActivePeriodLockException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Manages AcademicPeriodLocks, enforces hierarchical lock checks across Academic workflows,
 * prevents duplicate active locks (Safeguard #1), and applies Maker-Checker approved unlocks.
 */
class AcademicLockService
{
    public const UNLOCK_ACTION_TYPE = 'academic.period_unlock';

    public function __construct(
        private readonly AuditChainService $auditChainService,
        private readonly CampusQueryService $campusQueryService,
    ) {}

    /**
     * Lock an academic session/term scope inside a serialized DB transaction.
     *
     * @throws DuplicateActivePeriodLockException|InvalidArgumentException
     */
    public function lock(
        int $sessionId,
        string $lockScope,
        int $actorUserId,
        ?string $actorRole = null,
        ?int $campusId = null,
        ?int $termId = null,
    ): AcademicPeriodLock {
        if (!in_array($lockScope, [
            AcademicPeriodLock::SCOPE_ATTENDANCE,
            AcademicPeriodLock::SCOPE_MARKS,
            AcademicPeriodLock::SCOPE_SESSION_ALL,
        ], true)) {
            throw new InvalidArgumentException("Unsupported academic lock scope [{$lockScope}].");
        }

        if ($campusId !== null && !$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or does not exist.");
        }

        return DB::connection('tenant')->transaction(function () use (
            $sessionId,
            $lockScope,
            $actorUserId,
            $actorRole,
            $campusId,
            $termId,
        ): AcademicPeriodLock {
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->whereKey($sessionId)->lockForUpdate()->firstOrFail();

            if ($termId !== null) {
                $termBelongs = Term::query()
                    ->whereKey($termId)
                    ->where('academic_session_id', $session->id)
                    ->exists();

                if (!$termBelongs) {
                    throw new InvalidArgumentException("Term [{$termId}] does not belong to AcademicSession [{$session->id}].");
                }
            }

            $duplicateQuery = AcademicPeriodLock::query()
                ->where('academic_session_id', $session->id)
                ->where('lock_scope', $lockScope)
                ->where('is_active', true);

            $campusId === null
                ? $duplicateQuery->whereNull('campus_id')
                : $duplicateQuery->where('campus_id', $campusId);

            $termId === null
                ? $duplicateQuery->whereNull('term_id')
                : $duplicateQuery->where('term_id', $termId);

            if ($duplicateQuery->lockForUpdate()->exists()) {
                throw new DuplicateActivePeriodLockException(
                    "An active [{$lockScope}] lock already exists for session [{$session->session_code}]."
                );
            }

            /** @var AcademicPeriodLock $lock */
            $lock = AcademicPeriodLock::query()->create([
                'campus_id' => $campusId,
                'academic_session_id' => $session->id,
                'term_id' => $termId,
                'lock_scope' => $lockScope,
                'is_active' => true,
                'locked_by_user_id' => $actorUserId,
                'locked_at' => now(),
            ]);

            if ($lockScope === AcademicPeriodLock::SCOPE_SESSION_ALL && $campusId === null) {
                if ($termId === null) {
                    $session->update([
                        'is_locked' => true,
                        'locked_at' => now(),
                    ]);
                } else {
                    Term::query()->whereKey($termId)->update(['is_locked' => true]);
                }
            }

            $this->auditChainService->recordTenantAudit(
                eventType: 'academic_period_locked',
                payload: [
                    'lock_id' => $lock->id,
                    'academic_session_id' => $session->id,
                    'session_code' => $session->session_code,
                    'term_id' => $termId,
                    'campus_id' => $campusId,
                    'lock_scope' => $lockScope,
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                campusId: $campusId,
                auditableType: AcademicPeriodLock::class,
                auditableId: (int) $lock->id,
            );

            event(new AcademicPeriodLocked(
                lockId: (int) $lock->id,
                sessionId: (int) $session->id,
                lockScope: $lockScope,
                campusId: $campusId,
                termId: $termId,
            ));

            return $lock->refresh();
        });
    }

    /**
     * Check whether a given session/term/campus/scope is locked.
     */
    public function isLocked(
        int $sessionId,
        string $scope = AcademicPeriodLock::SCOPE_SESSION_ALL,
        ?int $campusId = null,
        ?int $termId = null,
    ): bool {
        if ($campusId === null && $termId === null) {
            $sessionLocked = AcademicSession::query()
                ->whereKey($sessionId)
                ->where('is_locked', true)
                ->exists();

            if ($sessionLocked) {
                return true;
            }
        }

        if ($termId !== null && $campusId === null) {
            $termLocked = Term::query()
                ->whereKey($termId)
                ->where('is_locked', true)
                ->exists();

            if ($termLocked) {
                return true;
            }
        }

        $scopes = $scope === AcademicPeriodLock::SCOPE_SESSION_ALL
            ? [AcademicPeriodLock::SCOPE_SESSION_ALL]
            : [$scope, AcademicPeriodLock::SCOPE_SESSION_ALL];

        $query = AcademicPeriodLock::query()
            ->where('academic_session_id', $sessionId)
            ->where('is_active', true)
            ->whereIn('lock_scope', $scopes);

        if ($campusId === null) {
            $query->whereNull('campus_id');
        } else {
            $query->where(function ($sub) use ($campusId): void {
                $sub->whereNull('campus_id')->orWhere('campus_id', $campusId);
            });
        }

        if ($termId === null) {
            $query->whereNull('term_id');
        } else {
            $query->where(function ($sub) use ($termId): void {
                $sub->whereNull('term_id')->orWhere('term_id', $termId);
            });
        }

        return $query->exists();
    }

    /**
     * @throws PeriodLockedException
     */
    public function assertPeriodUnlocked(
        int $sessionId,
        string $scope = AcademicPeriodLock::SCOPE_SESSION_ALL,
        ?int $campusId = null,
        ?int $termId = null,
    ): void {
        if ($this->isLocked($sessionId, $scope, $campusId, $termId)) {
            throw new PeriodLockedException(
                "Academic period for session [{$sessionId}] is locked under scope [{$scope}]; Maker-Checker unlock is required."
            );
        }
    }

    /**
     * Executed strictly via Maker-Checker `UnlockAcademicPeriodApprovalHandler` inside ApprovalService's transaction.
     */
    public function applyApprovedUnlock(
        int $lockId,
        int $approvalRequestId,
        int $checkerUserId,
        ?string $checkerRole,
        string $checkerReason,
    ): AcademicPeriodLock {
        /** @var AcademicPeriodLock $lock */
        $lock = AcademicPeriodLock::query()->whereKey($lockId)->lockForUpdate()->firstOrFail();

        if (!$lock->is_active) {
            throw new LogicException("AcademicPeriodLock [{$lockId}] is already unlocked.");
        }

        $lock->update([
            'is_active' => false,
            'unlocked_by_user_id' => $checkerUserId,
            'unlocked_at' => now(),
            'unlock_reason' => trim($checkerReason),
            'unlock_approval_request_id' => $approvalRequestId,
        ]);

        if ($lock->lock_scope === AcademicPeriodLock::SCOPE_SESSION_ALL && $lock->campus_id === null) {
            if ($lock->term_id === null) {
                $stillLocked = AcademicPeriodLock::query()
                    ->where('academic_session_id', $lock->academic_session_id)
                    ->where('lock_scope', AcademicPeriodLock::SCOPE_SESSION_ALL)
                    ->whereNull('campus_id')
                    ->whereNull('term_id')
                    ->where('is_active', true)
                    ->exists();

                if (!$stillLocked) {
                    AcademicSession::query()
                        ->whereKey($lock->academic_session_id)
                        ->update(['is_locked' => false, 'locked_at' => null]);
                }
            } else {
                $stillLocked = AcademicPeriodLock::query()
                    ->where('academic_session_id', $lock->academic_session_id)
                    ->where('term_id', $lock->term_id)
                    ->where('lock_scope', AcademicPeriodLock::SCOPE_SESSION_ALL)
                    ->whereNull('campus_id')
                    ->where('is_active', true)
                    ->exists();

                if (!$stillLocked) {
                    Term::query()->whereKey($lock->term_id)->update(['is_locked' => false]);
                }
            }
        }

        $this->auditChainService->recordTenantAudit(
            eventType: 'academic_period_unlocked',
            payload: [
                'lock_id' => $lock->id,
                'academic_session_id' => $lock->academic_session_id,
                'term_id' => $lock->term_id,
                'campus_id' => $lock->campus_id,
                'lock_scope' => $lock->lock_scope,
                'approval_request_id' => $approvalRequestId,
                'unlock_reason' => trim($checkerReason),
            ],
            actorUserId: $checkerUserId,
            actorRole: $checkerRole,
            campusId: $lock->campus_id,
            auditableType: AcademicPeriodLock::class,
            auditableId: (int) $lock->id,
        );

        event(new AcademicPeriodUnlocked(
            lockId: (int) $lock->id,
            sessionId: (int) $lock->academic_session_id,
            approvalRequestId: $approvalRequestId,
            checkerUserId: $checkerUserId,
        ));

        return $lock->refresh();
    }
}
