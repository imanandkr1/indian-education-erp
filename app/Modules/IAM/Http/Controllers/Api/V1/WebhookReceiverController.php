<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Api\V1;

use App\Modules\IAM\Services\AuditChainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Stage 5 Webhook Ingress Receiver (guarded by WebhookTenantResolverMiddleware).
 * Reached ONLY after HMAC-SHA256 signature verification and tenant initialization.
 */
class WebhookReceiverController extends Controller
{
    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    public function handle(Request $request, string $provider): JsonResponse
    {
        $this->auditChainService->recordTenantAudit(
            eventType: 'webhook_verified_received',
            payload: [
                'provider' => strtolower($provider),
                'event' => (string) $request->input('event', 'unknown'),
            ],
            actorUserId: null,
            actorRole: 'webhook_ingress',
        );

        return response()->json([
            'status' => 'ok',
            'data' => [
                'provider' => strtolower($provider),
                'tenant_id' => (string) tenant('id'),
                'accepted' => true,
            ],
        ], 202);
    }
}
