<?php

declare(strict_types=1);

namespace App\Support\Tenancy\Middleware;

use App\Modules\Platform\Models\Central\Domain;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Central\TenantWebhookRoute;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pattern A/B/C Webhook Tenant Resolver Middleware.
 *
 * Security Invariant (docs/08-tenant-architecture.md §5):
 *  - Verifies provider HMAC-SHA256 signature and optional replay timestamp
 *    strictly BEFORE initializing TenantConnection or writing any Tenant DB row.
 *  - Unmapped tenants or invalid signatures immediately abort with 401/403/404.
 */
class WebhookTenantResolverMiddleware
{
    private const MAX_REPLAY_AGE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $provider = strtolower((string) $request->route('provider', ''));

        if ($provider === '') {
            return response()->json(['status' => 'error', 'code' => 'WEBHOOK_PROVIDER_MISSING'], 404);
        }

        $routeRecord = $this->resolveWebhookRoute($request, $provider);

        if (!$routeRecord || !$routeRecord->is_active) {
            return response()->json(['status' => 'error', 'code' => 'WEBHOOK_ROUTE_NOT_FOUND'], 404);
        }

        // Verify optional replay window header before cryptographic check.
        $timestampHeader = $request->header('X-Webhook-Timestamp');
        if ($timestampHeader !== null && ctype_digit($timestampHeader)) {
            if (abs(time() - (int) $timestampHeader) > self::MAX_REPLAY_AGE_SECONDS) {
                return response()->json(['status' => 'error', 'code' => 'WEBHOOK_REPLAY_EXPIRED'], 401);
            }
        }

        $providedSignature = (string) ($request->header('X-Webhook-Signature')
            ?? $request->header('X-Hub-Signature-256')
            ?? '');

        if ($providedSignature === '') {
            return response()->json(['status' => 'error', 'code' => 'WEBHOOK_SIGNATURE_MISSING'], 401);
        }

        $normalizedSig = str_starts_with($providedSignature, 'sha256=')
            ? substr($providedSignature, 7)
            : $providedSignature;

        $secret = (string) $routeRecord->encrypted_webhook_secret;
        $rawBody = $request->getContent();
        $expectedSig = hash_hmac('sha256', $rawBody, $secret);

        if (!hash_equals($expectedSig, strtolower($normalizedSig))) {
            return response()->json(['status' => 'error', 'code' => 'WEBHOOK_SIGNATURE_INVALID'], 403);
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::on('central')->find($routeRecord->tenant_id);

        if (!$tenant || $tenant->status === 'suspended' || $tenant->status === 'archived') {
            return response()->json(['status' => 'error', 'code' => 'WEBHOOK_TENANT_INACTIVE'], 404);
        }

        // Signature verified cleanly — only now initialize Tenant DB context.
        tenancy()->initialize($tenant);
        $request->attributes->set('webhook_route', $routeRecord);

        return $next($request);
    }

    private function resolveWebhookRoute(Request $request, string $provider): ?TenantWebhookRoute
    {
        $mode = (string) config('erp.tenancy_mode', 'saas');
        $routingKey = $this->extractRoutingKey($request);

        // Pattern C: Standalone single-institution mode.
        if ($mode === 'standalone') {
            $standaloneId = (string) config('erp.standalone_tenant_id', '');

            if ($standaloneId === '') {
                return null;
            }

            return TenantWebhookRoute::on('central')
                ->where('tenant_id', $standaloneId)
                ->where('provider', $provider)
                ->when($routingKey !== null, fn ($q) => $q->where('external_routing_key', $routingKey))
                ->first();
        }

        // Pattern A (tenant_uuid in URL path) or tenant host resolution.
        $tenantUuid = $request->route('tenant_uuid');
        if (is_string($tenantUuid) && $tenantUuid !== '') {
            return TenantWebhookRoute::on('central')
                ->where('tenant_id', $tenantUuid)
                ->where('provider', $provider)
                ->when($routingKey !== null, fn ($q) => $q->where('external_routing_key', $routingKey))
                ->first();
        }

        $centralDomains = array_map('strtolower', (array) config('tenancy.central_domains', []));
        $host = strtolower($request->getHost());

        if (!in_array($host, $centralDomains, true)) {
            $domain = Domain::on('central')->where('domain', $host)->first();

            if (!$domain) {
                return null;
            }

            return TenantWebhookRoute::on('central')
                ->where('tenant_id', $domain->tenant_id)
                ->where('provider', $provider)
                ->when($routingKey !== null, fn ($q) => $q->where('external_routing_key', $routingKey))
                ->first();
        }

        // Pattern B: Central aggregator lookup by (provider, external_routing_key).
        if ($routingKey === null) {
            return null;
        }

        return TenantWebhookRoute::on('central')
            ->where('provider', $provider)
            ->where('external_routing_key', $routingKey)
            ->first();
    }

    private function extractRoutingKey(Request $request): ?string
    {
        $headerKey = $request->header('X-Routing-Key');
        if (is_string($headerKey) && trim($headerKey) !== '') {
            return trim($headerKey);
        }

        $inputKey = $request->input('routing_key') ?? $request->input('phone_number_id');

        return is_string($inputKey) && trim($inputKey) !== '' ? trim($inputKey) : null;
    }
}
