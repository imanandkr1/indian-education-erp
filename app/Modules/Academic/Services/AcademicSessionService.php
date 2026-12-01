<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Events\AcademicSessionActivated;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\IAM\Services\AuditChainService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Manages configurable AcademicSessions (arbitrary starts_on/ends_on dates),
 * 1..N ordered Terms, atomic single-current activation, and lock enforcement.
 */
class AcademicSessionService
{
    public function __construct(
        private readonly AcademicLockService $lockService,
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidAcademicDateRangeException
     */
    public function createSession(array $attributes): AcademicSession
    {
        $startsOn = CarbonImmutable::parse((string) $attributes['starts_on'])->startOfDay();
        $endsOn = CarbonImmutable::parse((string) $attributes['ends_on'])->startOfDay();

        if ($endsOn->lte($startsOn)) {
            throw new InvalidAcademicDateRangeException('Academic session end date must be strictly after start date.');
        }

        return DB::connection('tenant')->transaction(function () use ($attributes): AcademicSession {
            $wantCurrent = (bool) ($attributes['is_current'] ?? false);
            if ($wantCurrent) {
                AcademicSession::query()->lockForUpdate()->update(['is_current' => false]);
            }

            /** @var AcademicSession */
            return AcademicSession::query()->create(array_merge($attributes, [
                'is_current' => $wantCurrent,
                'is_locked' => (bool) ($attributes['is_locked'] ?? false),
            ]));
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidAcademicDateRangeException|PeriodLockedException
     */
    public function updateSession(AcademicSession $session, array $attributes): AcademicSession
    {
        $this->lockService->assertPeriodUnlocked((int) $session->id, AcademicPeriodLock::SCOPE_SESSION_ALL);

        $startsOn = CarbonImmutable::parse((string) ($attributes['starts_on'] ?? $session->starts_on->toDateString()))->startOfDay();
        $endsOn = CarbonImmutable::parse((string) ($attributes['ends_on'] ?? $session->ends_on->toDateString()))->startOfDay();

        if ($endsOn->lte($startsOn)) {
            throw new InvalidAcademicDateRangeException('Academic session end date must be strictly after start date.');
        }

        $session->update($attributes);

        return $session->refresh();
    }

    /**
     * Atomically mark an unlocked AcademicSession as current and record audit trail.
     *
     * @throws PeriodLockedException
     */
    public function activate(AcademicSession $session, int $actorUserId, ?string $actorRole = null): AcademicSession
    {
        if ($session->is_locked || $this->lockService->isLocked((int) $session->id, AcademicPeriodLock::SCOPE_SESSION_ALL)) {
            throw new PeriodLockedException(
                "Locked AcademicSession [{$session->session_code}] cannot be activated without Maker-Checker unlock."
            );
        }

        return DB::connection('tenant')->transaction(function () use ($session, $actorUserId, $actorRole): AcademicSession {
            AcademicSession::query()->lockForUpdate()->update(['is_current' => false]);

            $session->update(['is_current' => true]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'academic_session_activated',
                payload: [
                    'academic_session_id' => $session->id,
                    'session_code' => $session->session_code,
                    'starts_on' => $session->starts_on->toDateString(),
                    'ends_on' => $session->ends_on->toDateString(),
                ],
                actorUserId: $actorUserId,
                actorRole: $actorRole,
                auditableType: AcademicSession::class,
                auditableId: (int) $session->id,
            );

            event(new AcademicSessionActivated(
                sessionId: (int) $session->id,
                sessionCode: $session->session_code,
                actorUserId: $actorUserId,
            ));

            return $session->refresh();
        });
    }

    /**
     * Create or update a Term inside an AcademicSession, validating date containment
     * and non-overlapping sibling term windows.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidAcademicDateRangeException|PeriodLockedException
     */
    public function saveTerm(AcademicSession $session, array $attributes, ?Term $existingTerm = null): Term
    {
        $this->lockService->assertPeriodUnlocked(
            sessionId: (int) $session->id,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            termId: $existingTerm?->id,
        );

        $termStart = CarbonImmutable::parse((string) $attributes['starts_on'])->startOfDay();
        $termEnd = CarbonImmutable::parse((string) $attributes['ends_on'])->startOfDay();
        $sessionStart = CarbonImmutable::parse($session->starts_on->toDateString())->startOfDay();
        $sessionEnd = CarbonImmutable::parse($session->ends_on->toDateString())->startOfDay();

        if ($termEnd->lt($termStart)) {
            throw new InvalidAcademicDateRangeException('Term end date cannot be before term start date.');
        }

        if ($termStart->lt($sessionStart) || $termEnd->gt($sessionEnd)) {
            throw new InvalidAcademicDateRangeException(
                "Term dates ({$termStart->toDateString()} to {$termEnd->toDateString()}) must fall inside AcademicSession [{$session->session_code}]."
            );
        }

        $overlapExists = Term::query()
            ->where('academic_session_id', $session->id)
            ->when($existingTerm !== null, fn ($q) => $q->where('id', '!=', $existingTerm->id))
            ->whereDate('starts_on', '<=', $termEnd->toDateString())
            ->whereDate('ends_on', '>=', $termStart->toDateString())
            ->exists();

        if ($overlapExists) {
            throw new InvalidAcademicDateRangeException(
                "Term date range ({$termStart->toDateString()} to {$termEnd->toDateString()}) overlaps an existing term in session [{$session->session_code}]."
            );
        }

        return DB::connection('tenant')->transaction(function () use ($session, $attributes, $existingTerm): Term {
            $payload = array_merge($attributes, ['academic_session_id' => $session->id]);

            if ($existingTerm !== null) {
                $existingTerm->update($payload);

                return $existingTerm->refresh();
            }

            /** @var Term */
            return Term::query()->create($payload);
        });
    }

    /**
     * @throws PeriodLockedException
     */
    public function deleteTerm(Term $term): void
    {
        $this->lockService->assertPeriodUnlocked(
            sessionId: (int) $term->academic_session_id,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            termId: (int) $term->id,
        );

        $term->delete();
    }
}
