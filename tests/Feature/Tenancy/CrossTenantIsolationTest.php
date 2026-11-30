<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\TenantRole;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Central\TenantWebhookRoute;
use Database\Seeders\PlatformRbacSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\Jobs\TenantProbeAuditJob;

/**
 * Mandatory Cross-Tenant Isolation Suite (TEN-01 through TEN-07).
 *
 * Run: php artisan test --filter=CrossTenantIsolationTest
 */

/**
 * Provision an isolated ephemeral tenant via CreateTenantWithDatabaseAction.
 *
 * @param  list<string>  $createdTenantIds
 * @param  list<string>  $createdDbs
 */
function ctiProvisionTenant(string $prefix, string $domain, array &$createdTenantIds, array &$createdDbs): Tenant
{
    $slug = $prefix.'-'.strtolower(Str::random(6));
    $dbName = 'erp_cti_'.$prefix.'_'.strtolower(Str::random(6));

    /** @var CreateTenantWithDatabaseAction $action */
    $action = app(CreateTenantWithDatabaseAction::class);
    $tenant = $action->execute([
        'name' => 'School '.strtoupper($prefix),
        'slug' => $slug,
        'domain' => $domain,
        'tenancy_mode' => 'saas',
        'tenancy_db_name' => $dbName,
        'is_demo_sandbox' => true,
    ]);

    $createdTenantIds[] = $tenant->id;
    $createdDbs[] = $dbName;

    return $tenant;
}

/**
 * Drop all ephemeral tenant databases & central rows safely.
 *
 * @param  list<string>  $createdTenantIds
 * @param  list<string>  $createdDbs
 */
function ctiCleanup(array $createdTenantIds, array $createdDbs): void
{
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    if ($createdTenantIds !== []) {
        DB::connection('central')->table('tenant_webhook_routes')->whereIn('tenant_id', $createdTenantIds)->delete();
        DB::connection('central')->table('tenant_feature_flags')->whereIn('tenant_id', $createdTenantIds)->delete();
        DB::connection('central')->table('tenant_migration_runs')->whereIn('tenant_id', $createdTenantIds)->delete();
        DB::connection('central')->table('domains')->whereIn('tenant_id', $createdTenantIds)->delete();
        DB::connection('central')->table('tenants')->whereIn('id', $createdTenantIds)->delete();
    }

    if ($createdDbs !== []) {
        $host = (string) config('database.connections.central.host', '127.0.0.1');
        $port = (string) config('database.connections.central.port', '3306');
        $user = (string) config('database.connections.central.username', 'erp_local');
        $pass = (string) config('database.connections.central.password', '');
        $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        foreach ($createdDbs as $db) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
        }
    }
}

describe('Cross-Tenant Isolation Suite (TEN-01 through TEN-07)', function () {

    it('TEN-01: isolates MySQL Tenant DBs even when sequential User ID #1 exists in both tenants', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $alphaDomain = 'alpha-'.strtolower(Str::random(5)).'.erp.test';
            $betaDomain = 'beta-'.strtolower(Str::random(5)).'.erp.test';

            $tenantA = ctiProvisionTenant('alpha', $alphaDomain, $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('beta', $betaDomain, $tenantIds, $dbs);

            tenancy()->initialize($tenantA);
            $userA = User::query()->create([
                'name' => 'Alpha Teacher One',
                'email' => 'teacher1@alpha.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $userA->assignRole('class_teacher');
            $tokenA = $userA->createToken('pwa')->plainTextToken;
            $userAId = $userA->id;
            tenancy()->end();

            tenancy()->initialize($tenantB);
            $userB = User::query()->create([
                'name' => 'Beta Confidential Teacher One',
                'email' => 'teacher1@beta.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $userB->assignRole('class_teacher');
            $userBId = $userB->id;
            tenancy()->end();

            expect($userAId)->toBe(1);
            expect($userBId)->toBe(1);

            $response = $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$alphaDomain}/api/v1/auth/me");

            $response->assertOk()
                ->assertJsonPath('data.user.id', 1)
                ->assertJsonPath('data.user.name', 'Alpha Teacher One');

            expect($response->getContent())->not->toContain('Beta Confidential');
        } finally {
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-02: enforces strict Central erp_central_session vs Tenant erp_tenant_session cookies, guards & Sanctum host binding', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            (new PlatformRbacSeeder)->run();

            $alphaDomain = 'ten02-a-'.strtolower(Str::random(5)).'.erp.test';
            $betaDomain = 'ten02-b-'.strtolower(Str::random(5)).'.erp.test';

            $tenantA = ctiProvisionTenant('t02a', $alphaDomain, $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('t02b', $betaDomain, $tenantIds, $dbs);

            // 1. Central /platform login must set `erp_central_session` cookie (never `erp_tenant_session`).
            $centralLoginResp = $this->get('http://localhost/platform/login');
            $centralLoginResp->assertOk();
            $centralCookies = collect($centralLoginResp->headers->getCookies())->map->getName()->all();
            expect($centralCookies)->toContain('erp_central_session');
            expect($centralCookies)->not->toContain('erp_tenant_session');

            // 2. Tenant /admin login must set `erp_tenant_session` cookie (never `erp_central_session`).
            $tenantLoginResp = $this->get("http://{$alphaDomain}/admin/login");
            $tenantLoginResp->assertOk();
            $tenantCookies = collect($tenantLoginResp->headers->getCookies())->map->getName()->all();
            expect($tenantCookies)->toContain('erp_tenant_session');
            expect($tenantCookies)->not->toContain('erp_central_session');

            // 3. Cross-plane host lock: /platform is 404 on tenant domain; /admin is 404 on central domain in saas mode.
            $this->get("http://{$alphaDomain}/platform/login")->assertStatus(404);
            $this->get('http://localhost/admin/login')->assertStatus(404);

            // 4. Authenticated `platform` session is rejected by Tenant `/admin` guard.
            $platformEmail = 'ops-'.strtolower(Str::random(6)).'@erp.test';
            $platformUser = PlatformUser::on('central')->create([
                'name' => 'Central Ops',
                'email' => $platformEmail,
                'password' => Hash::make('Secret@123'),
                'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
                'two_factor_confirmed_at' => now(),
                'is_active' => true,
            ]);
            $platformUser->assignRole('super_admin');

            $this->actingAs($platformUser, 'platform')
                ->get("http://{$alphaDomain}/admin")
                ->assertRedirect("http://{$alphaDomain}/admin/login");

            // 5. Authenticated Tenant `web` user is rejected by Central `/platform` guard,
            //    and Tenant A Sanctum token returns 401 on Tenant B's domain.
            tenancy()->initialize($tenantA);
            $userA = User::query()->create([
                'name' => 'Admin A',
                'email' => 'admina@alpha.test',
                'password' => Hash::make('Secret@123'),
                'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
                'two_factor_confirmed_at' => now(),
                'is_active' => true,
            ]);
            $userA->assignRole('school_admin');
            $tokenA = $userA->createToken('pwa')->plainTextToken;
            tenancy()->end();

            // Reset auth guards before testing Tenant web user against Central `/platform`.
            app('auth')->forgetGuards();

            $this->actingAs($userA, 'web')
                ->get('http://localhost/platform')
                ->assertRedirect('http://localhost/platform/login');

            // Clear in-memory `web` guard from actingAs() before verifying Bearer token across tenants.
            app('auth')->forgetGuards();

            $this->withHeaders(['Authorization' => "Bearer {$tokenA}"])
                ->getJson("http://{$betaDomain}/api/v1/auth/me")
                ->assertStatus(401);

            DB::connection('central')->table('platform_users')->where('id', $platformUser->id)->delete();
        } finally {
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-03: isolates Redis Cache keys and Spatie RBAC permission mutations per tenant', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            config(['cache.default' => 'redis']);

            $tenantA = ctiProvisionTenant('t03a', 't03a-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('t03b', 't03b-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);

            tenancy()->initialize($tenantA);
            Cache::put('stage5_isolation_probe', 'tenant_a_secret', 120);
            $roleA = TenantRole::findByName('class_teacher', 'web');
            $roleA->revokePermissionTo('attendance.mark');
            expect($roleA->hasPermissionTo('attendance.mark'))->toBeFalse();
            tenancy()->end();

            tenancy()->initialize($tenantB);
            expect(Cache::get('stage5_isolation_probe'))->toBeNull();
            $roleB = TenantRole::findByName('class_teacher', 'web');
            expect($roleB->hasPermissionTo('attendance.mark'))->toBeTrue();
            tenancy()->end();
        } finally {
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-04: preserves exact Tenant DB context across queued Jobs & Bus::batch without leaking into Tenant B', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenantA = ctiProvisionTenant('t04a', 't04a-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('t04b', 't04b-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);

            config(['queue.default' => 'database']);

            // Dispatch queued job + Bus::batch while Tenant A context is active.
            tenancy()->initialize($tenantA);
            Bus::dispatch(new TenantProbeAuditJob('single_job'));
            Bus::batch([new TenantProbeAuditJob('batch_job')])->dispatch();
            tenancy()->end();

            // Inspect serialized payload stored in central `jobs` table confirms QueueTenancyBootstrapper captured Tenant A ID.
            $queuedRow = DB::connection('central')->table('jobs')->orderBy('id')->first();
            expect($queuedRow)->not->toBeNull();
            $payloadDecoded = json_decode((string) $queuedRow->payload, true);
            expect($payloadDecoded['tenant_id'] ?? null)->toBe($tenantA->id);

            // Process queued jobs cleanly via queue:work --once while in central context.
            $this->artisan('queue:work', ['--once' => true, '--tries' => 1])->assertExitCode(0);
            $this->artisan('queue:work', ['--once' => true, '--tries' => 1])->assertExitCode(0);

            tenancy()->initialize($tenantA);
            expect(AuditLog::query()->where('event_type', 'queued_job_tenant_probe')->count())->toBe(2);
            tenancy()->end();

            tenancy()->initialize($tenantB);
            expect(AuditLog::query()->where('event_type', 'queued_job_tenant_probe')->count())->toBe(0);
            tenancy()->end();
        } finally {
            DB::connection('central')->table('job_batches')->delete();
            DB::connection('central')->table('jobs')->delete();
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-05: scopes tenant_s3 disk root strictly to tenants/{tenant_id}/ per initialized tenant', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenantA = ctiProvisionTenant('t05a', 't05a-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('t05b', 't05b-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);

            tenancy()->initialize($tenantA);
            expect(config('filesystems.disks.tenant_s3.root'))->toBe("tenants/{$tenantA->id}/");
            tenancy()->end();

            tenancy()->initialize($tenantB);
            expect(config('filesystems.disks.tenant_s3.root'))->toBe("tenants/{$tenantB->id}/");
            tenancy()->end();
        } finally {
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-06: rejects Tenant A HMAC webhook targeting Tenant B with 403 before opening Tenant B database', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $tenantA = ctiProvisionTenant('t06a', 't06a-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);
            $tenantB = ctiProvisionTenant('t06b', 't06b-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);

            TenantWebhookRoute::on('central')->create([
                'tenant_id' => $tenantA->id,
                'provider' => 'razorpay',
                'external_routing_key' => 'rk_alpha_'.Str::random(6),
                'encrypted_webhook_secret' => 'alpha_super_secret_key',
                'is_active' => true,
            ]);

            $routeB = TenantWebhookRoute::on('central')->create([
                'tenant_id' => $tenantB->id,
                'provider' => 'razorpay',
                'external_routing_key' => 'rk_beta_'.Str::random(6),
                'encrypted_webhook_secret' => 'beta_super_secret_key',
                'is_active' => true,
            ]);

            $payloadJson = json_encode(['event' => 'payment.captured', 'routing_key' => $routeB->external_routing_key], JSON_THROW_ON_ERROR);
            $wrongSignature = hash_hmac('sha256', $payloadJson, 'alpha_super_secret_key');

            // Attack: Target Tenant B using Tenant A's HMAC secret.
            $this->call(
                method: 'POST',
                uri: "http://localhost/api/v1/webhooks/payments/razorpay/{$tenantB->id}",
                server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_X_WEBHOOK_SIGNATURE' => $wrongSignature,
                    'HTTP_X_WEBHOOK_TIMESTAMP' => (string) time(),
                ],
                content: $payloadJson,
            )->assertStatus(403)
                ->assertJsonPath('code', 'WEBHOOK_SIGNATURE_INVALID');

            // Verify zero writes landed in Tenant B audit_logs.
            tenancy()->initialize($tenantB);
            expect(AuditLog::query()->where('event_type', 'webhook_verified_received')->count())->toBe(0);
            tenancy()->end();

            // Legitimate webhook signed with Tenant B secret passes cleanly.
            $validSignature = hash_hmac('sha256', $payloadJson, 'beta_super_secret_key');
            $this->call(
                method: 'POST',
                uri: "http://localhost/api/v1/webhooks/payments/razorpay/{$tenantB->id}",
                server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_X_WEBHOOK_SIGNATURE' => $validSignature,
                    'HTTP_X_WEBHOOK_TIMESTAMP' => (string) time(),
                ],
                content: $payloadJson,
            )->assertStatus(202)
                ->assertJsonPath('data.tenant_id', $tenantB->id);

            tenancy()->initialize($tenantB);
            expect(AuditLog::query()->where('event_type', 'webhook_verified_received')->count())->toBe(1);
            tenancy()->end();
        } finally {
            ctiCleanup($tenantIds, $dbs);
        }
    });

    it('TEN-07: executes identically in TENANCY_MODE=standalone pointing automatically to STANDALONE_TENANT_ID', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $standaloneTenant = ctiProvisionTenant('standalone', 'standalone-'.strtolower(Str::random(4)).'.erp.test', $tenantIds, $dbs);

            config([
                'erp.tenancy_mode' => 'standalone',
                'erp.standalone_tenant_id' => $standaloneTenant->id,
            ]);

            $this->getJson('http://localhost/_tenant/context')
                ->assertOk()
                ->assertJsonPath('tenant_id', $standaloneTenant->id)
                ->assertJsonPath('tenancy_mode', 'standalone');

            $loginResp = $this->get('http://localhost/admin/login');
            $loginResp->assertOk();
            $cookies = collect($loginResp->headers->getCookies())->map->getName()->all();
            expect($cookies)->toContain('erp_tenant_session');
        } finally {
            config([
                'erp.tenancy_mode' => 'saas',
                'erp.standalone_tenant_id' => null,
            ]);
            ctiCleanup($tenantIds, $dbs);
        }
    });

});
