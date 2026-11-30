<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * HealthController
 *
 * Provides a lightweight application health check endpoint.
 *
 * GET /api/health
 *
 * Response (200 OK — healthy):
 *   {
 *     "status": "ok",
 *     "app": true,
 *     "database": true,
 *     "redis": true
 *   }
 *
 * Response (503 Service Unavailable — degraded):
 *   {
 *     "status": "degraded",
 *     "app": true,
 *     "database": false,
 *     "redis": true
 *   }
 *
 * Security:
 *  - NEVER exposes config values, secrets, stack traces, or service versions.
 *  - No authentication required (suitable for load-balancer / uptime probes).
 *  - Response is intentionally minimal to avoid information disclosure.
 */
class HealthController extends Controller
{
    /**
     * Check application health.
     */
    public function check(Request $request): JsonResponse
    {
        $checks = [
            'app' => true,
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
        ];

        $allHealthy = !in_array(false, $checks, strict: true);

        return response()->json([
            'status' => $allHealthy ? 'ok' : 'degraded',
            ...$checks,
        ], $allHealthy ? 200 : 503);
    }

    /**
     * Ping the central database.
     */
    private function checkDatabase(): bool
    {
        try {
            DB::connection('central')->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ping Redis using the PING command.
     */
    private function checkRedis(): bool
    {
        try {
            $pong = Redis::ping();

            // predis returns a Status object; phpredis returns '+PONG' string.
            // A falsy value (false, empty string, 0) indicates failure.
            return (bool) $pong;
        } catch (Throwable) {
            return false;
        }
    }
}
