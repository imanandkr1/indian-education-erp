<?php

declare(strict_types=1);

/**
 * Health Endpoint Tests
 *
 * Tests for GET /api/health
 *
 * Run: php artisan test --filter=HealthEndpointTest
 */
it('returns HTTP 200 ok with database and redis up when Redis is reachable', function () {
    $response = $this->getJson('/api/health');

    $response->assertStatus(200)
        ->assertJsonStructure(['status', 'app', 'database', 'redis'])
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('app', true)
        ->assertJsonPath('database', true)
        ->assertJsonPath('redis', true);
});

it('health response contains boolean values for each service check', function () {
    $response = $this->getJson('/api/health');

    $data = $response->json();

    expect($data['app'])->toBeBool();
    expect($data['database'])->toBeBool();
    expect($data['redis'])->toBeBool();
});

it('reports app as true (Laravel bootstrap succeeded)', function () {
    $response = $this->getJson('/api/health');

    $response->assertJsonPath('app', true);
});

it('status field is either ok or degraded', function () {
    $response = $this->getJson('/api/health');

    $status = $response->json('status');
    expect($status)->toBeIn(['ok', 'degraded']);
});

it('health endpoint does not require authentication', function () {
    // If auth middleware were applied, we would get 401 — not 200/503.
    $response = $this->getJson('/api/health');

    expect($response->status())->not->toBe(401);
    expect($response->status())->not->toBe(403);
});

it('does not expose config values or secrets in the health response', function () {
    $response = $this->getJson('/api/health');

    $responseBody = (string) $response->getContent();

    expect($responseBody)
        ->not->toContain('APP_KEY')
        ->not->toContain('DB_PASSWORD')
        ->not->toContain('erp_local_123')
        ->not->toContain('REDIS_PASSWORD')
        ->not->toContain('BLIND_INDEX_KEY')
        ->not->toContain('stack_trace')
        ->not->toContain('Exception');
});

it('returns a JSON content-type header', function () {
    $response = $this->getJson('/api/health');

    expect($response->headers->get('content-type'))->toContain('application/json');
});
