<?php

declare(strict_types=1);

namespace App\Modules\Student\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ConsentService;
use App\Modules\Student\Services\StudentQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuardianPortalController extends Controller
{
    public function __construct(
        private readonly StudentQueryService $studentQueryService,
        private readonly ConsentService $consentService,
    ) {}

    public function children(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $guardianId = $this->studentQueryService->findGuardianIdForUser((int) $user->id);

        if (!$user->hasPermissionTo('students.view') || (!$user->hasRole('guardian') && $guardianId === null)) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'Guardian access is required to view linked children.',
            ], 403);
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'children' => $this->studentQueryService->linkedChildrenSummaryForUser((int) $user->id),
            ],
        ]);
    }

    public function consentsIndex(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasAnyPermission(['consents.manage', 'consents.view'])) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to view parental consents.',
            ], 403);
        }

        $validated = $request->validate([
            'student_id' => ['nullable', 'integer'],
        ]);

        $guardianId = $this->studentQueryService->findGuardianIdForUser((int) $user->id);
        if ($guardianId === null) {
            return response()->json([
                'status' => 'error',
                'code' => 'GUARDIAN_PROFILE_REQUIRED',
                'message' => 'No guardian profile is linked to this account.',
            ], 403);
        }

        $studentId = isset($validated['student_id']) ? (int) $validated['student_id'] : null;
        if ($studentId !== null && !$this->studentQueryService->guardianOwnsStudent((int) $user->id, $studentId)) {
            return response()->json([
                'status' => 'error',
                'code' => 'STUDENT_NOT_LINKED',
                'message' => 'You may only view consents for your linked children.',
            ], 403);
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'guardian_id' => $guardianId,
                'consents' => $this->consentService->listForGuardian($guardianId, $studentId),
            ],
        ]);
    }

    public function consentsUpdate(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (!$user->hasPermissionTo('consents.manage')) {
            return response()->json([
                'status' => 'error',
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to update parental consents.',
            ], 403);
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
            'consent_category' => ['required', 'string', 'max:64'],
            'channel' => ['required', 'in:'.implode(',', ConsentService::CHANNELS)],
            'is_granted' => ['required', 'boolean'],
            'purpose_text' => ['nullable', 'string', 'max:500'],
            'policy_version' => ['nullable', 'string', 'max:32'],
            'verification_method' => ['nullable', 'string', 'max:32'],
        ]);

        $guardianId = $this->studentQueryService->findGuardianIdForUser((int) $user->id);
        $studentId = (int) $validated['student_id'];

        if ($guardianId === null || !$this->studentQueryService->guardianOwnsStudent((int) $user->id, $studentId)) {
            return response()->json([
                'status' => 'error',
                'code' => 'STUDENT_NOT_LINKED',
                'message' => 'You may only manage parental consents for your own linked children.',
            ], 403);
        }

        $consentId = $this->consentService->recordConsent(
            guardianId: $guardianId,
            studentId: $studentId,
            consentCategory: (string) $validated['consent_category'],
            channel: (string) $validated['channel'],
            isGranted: (bool) $validated['is_granted'],
            purposeText: (string) ($validated['purpose_text'] ?? 'School institutional notices and academic updates'),
            policyVersion: (string) ($validated['policy_version'] ?? '2026.1'),
            verificationMethod: (string) ($validated['verification_method'] ?? 'portal_session'),
            actorUserId: (int) $user->id,
            actorRole: $user->getRoleNames()->first(),
        );

        return response()->json([
            'status' => 'ok',
            'data' => [
                'consent_id' => $consentId,
                'consents' => $this->consentService->listForGuardian($guardianId, $studentId),
            ],
        ]);
    }
}
