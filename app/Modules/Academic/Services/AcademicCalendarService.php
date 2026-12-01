<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Platform\Services\CampusQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class AcademicCalendarService
{
    public function __construct(
        private readonly AcademicLockService $lockService,
        private readonly CampusQueryService $campusQueryService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function saveEvent(array $attributes, ?AcademicCalendarEvent $existing = null): AcademicCalendarEvent
    {
        $sessionId = (int) ($attributes['academic_session_id'] ?? ($existing !== null ? $existing->academic_session_id : 0));
        $campusId = array_key_exists('campus_id', $attributes)
            ? ($attributes['campus_id'] !== null ? (int) $attributes['campus_id'] : null)
            : $existing?->campus_id;

        if ($campusId !== null && !$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or does not exist.");
        }

        $this->lockService->assertPeriodUnlocked(
            sessionId: $sessionId,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            campusId: $campusId,
        );

        /** @var AcademicSession $session */
        $session = AcademicSession::query()->findOrFail($sessionId);
        $startsOn = CarbonImmutable::parse((string) ($attributes['starts_on'] ?? $existing?->starts_on->toDateString()))->startOfDay();
        $endsOn = CarbonImmutable::parse((string) ($attributes['ends_on'] ?? $existing?->ends_on->toDateString()))->startOfDay();

        if ($endsOn->lt($startsOn)) {
            throw new InvalidAcademicDateRangeException('Calendar event end date cannot be before start date.');
        }

        $sessionStart = CarbonImmutable::parse($session->starts_on->toDateString())->startOfDay();
        $sessionEnd = CarbonImmutable::parse($session->ends_on->toDateString())->startOfDay();

        if ($startsOn->lt($sessionStart) || $endsOn->gt($sessionEnd)) {
            throw new InvalidAcademicDateRangeException(
                "Calendar event dates must fall inside AcademicSession [{$session->session_code}]."
            );
        }

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing->refresh();
        }

        /** @var AcademicCalendarEvent */
        return AcademicCalendarEvent::query()->create($attributes);
    }

    /**
     * @throws PeriodLockedException
     */
    public function deleteEvent(AcademicCalendarEvent $event): void
    {
        $this->lockService->assertPeriodUnlocked(
            sessionId: (int) $event->academic_session_id,
            scope: AcademicPeriodLock::SCOPE_SESSION_ALL,
            campusId: $event->campus_id,
        );

        $event->delete();
    }

    /**
     * Retrieve calendar events scoped to active campus (plus institution-wide null campus_id rows).
     *
     * @return Collection<int, AcademicCalendarEvent>
     */
    public function eventsForContext(
        ?int $campusId = null,
        ?int $sessionId = null,
        ?string $eventType = null,
    ): Collection {
        $query = AcademicCalendarEvent::query()->orderBy('starts_on')->orderBy('id');

        if ($campusId !== null) {
            $query->where(function ($sub) use ($campusId): void {
                $sub->whereNull('campus_id')->orWhere('campus_id', $campusId);
            });
        }

        if ($sessionId !== null) {
            $query->where('academic_session_id', $sessionId);
        }

        if ($eventType !== null) {
            $query->where('event_type', $eventType);
        }

        return $query->get();
    }
}
