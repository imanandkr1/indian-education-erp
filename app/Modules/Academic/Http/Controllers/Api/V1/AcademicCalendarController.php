<?php

declare(strict_types=1);

namespace App\Modules\Academic\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicCalendarController extends Controller
{
    public function __construct(
        private readonly AcademicCalendarService $calendarService,
        private readonly ActiveCampusContext $campusContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user->hasPermissionTo('academics.view')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to view academic calendar events.',
            ], 403);
        }

        $validated = $request->validate([
            'academic_session_id' => ['nullable', 'integer'],
            'campus_id' => ['nullable', 'integer'],
            'event_type' => ['nullable', 'in:holiday,exam_window,ptm,event,vacation'],
        ]);

        $requestedCampusId = isset($validated['campus_id']) ? (int) $validated['campus_id'] : null;

        if ($requestedCampusId !== null && !$this->campusContext->userCanAccessCampus($requestedCampusId, $user)) {
            return response()->json([
                'status' => 'error',
                'code' => 'CAMPUS_ACCESS_DENIED',
                'message' => 'Access denied for the requested campus.',
            ], 403);
        }

        $campusId = $requestedCampusId ?? $this->campusContext->getActiveCampusId($user);
        $sessionId = isset($validated['academic_session_id']) ? (int) $validated['academic_session_id'] : null;
        $eventType = isset($validated['event_type']) ? (string) $validated['event_type'] : null;

        $events = $this->calendarService->eventsForContext(
            campusId: $campusId,
            sessionId: $sessionId,
            eventType: $eventType,
        );

        return response()->json([
            'status' => 'ok',
            'data' => [
                'campus_id' => $campusId,
                'events' => $events->map(static fn (AcademicCalendarEvent $event): array => [
                    'id' => (int) $event->id,
                    'academic_session_id' => (int) $event->academic_session_id,
                    'campus_id' => $event->campus_id !== null ? (int) $event->campus_id : null,
                    'title' => $event->title,
                    'event_type' => $event->event_type,
                    'starts_on' => $event->starts_on->toDateString(),
                    'ends_on' => $event->ends_on->toDateString(),
                    'is_instructional_day' => (bool) $event->is_instructional_day,
                ])->values()->all(),
            ],
        ]);
    }
}
