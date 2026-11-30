<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;

/**
 * Auth API (/api/v1/auth/*) & Privileged TOTP 2FA Enforcement Tests.
 *
 * Run: php artisan test --filter=AuthApiAndTwoFactorTest
 */
describe('Sanctum API v1 Auth & Step-Up 2FA', function () {

    it('enforces mandatory 2FA challenge for privileged roles and supports /me, /refresh, /logout cleanly', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $domain = "auth-{$suffix}.erp.test";
            $dbName = 'erp_auth_'.$suffix;

            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Auth School '.$suffix,
                'slug' => 'auth-'.$suffix,
                'domain' => $domain,
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            $totpSecret = 'JBSWY3DPEHPK3PXP';

            tenancy()->initialize($tenant);

            $adminNo2fa = User::query()->create([
                'name' => 'Unconfigured Admin',
                'email' => 'no2fa@auth.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $adminNo2fa->assignRole('school_admin');

            $principalWith2fa = User::query()->create([
                'name' => 'Principal Verified',
                'email' => 'principal@auth.test',
                'phone' => '9899000001',
                'password' => Hash::make('Secret@123'),
                'two_factor_secret' => $totpSecret,
                'two_factor_confirmed_at' => now(),
                'is_active' => true,
            ]);
            $principalWith2fa->assignRole('principal');

            $teacher = User::query()->create([
                'name' => 'Class Teacher',
                'email' => 'teacher@auth.test',
                'phone' => '9899000002',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $teacher->assignRole('class_teacher');

            tenancy()->end();

            // 1. Unconfigured privileged role blocked from API login until 2FA configured.
            $this->postJson("http://{$domain}/api/v1/auth/login", [
                'identifier' => 'no2fa@auth.test',
                'password' => 'Secret@123',
                'device_name' => 'Admin Web',
            ])->assertStatus(403)
                ->assertJsonPath('code', 'TWO_FACTOR_SETUP_REQUIRED');

            // 2. Privileged Principal with confirmed 2FA receives challenge_token and verifies via TOTP OTP.
            $challengeResp = $this->postJson("http://{$domain}/api/v1/auth/login", [
                'identifier' => 'principal@auth.test',
                'password' => 'Secret@123',
                'device_name' => 'Principal Tablet',
            ])->assertOk()
                ->assertJsonPath('data.requires_2fa', true);

            $challengeToken = (string) $challengeResp->json('data.challenge_token');
            $otpCode = app(Google2FA::class)->getCurrentOtp($totpSecret);

            $verifyResp = $this->postJson("http://{$domain}/api/v1/auth/2fa/verify", [
                'challenge_token' => $challengeToken,
                'otp_code' => $otpCode,
            ])->assertOk()
                ->assertJsonPath('data.user.roles.0', 'principal');

            $principalToken = (string) $verifyResp->json('data.token');

            // 3. `/me` returns masked PII, roles, and expires/rotates via `/refresh` & `/logout`.
            $this->withHeaders(['Authorization' => "Bearer {$principalToken}"])
                ->getJson("http://{$domain}/api/v1/auth/me")
                ->assertOk()
                ->assertJsonPath('data.user.phone_masked', '••••••0001')
                ->assertJsonPath('data.user.two_factor_enabled', true);

            $refreshResp = $this->withHeaders(['Authorization' => "Bearer {$principalToken}"])
                ->postJson("http://{$domain}/api/v1/auth/refresh")
                ->assertOk();

            $rotatedToken = (string) $refreshResp->json('data.token');
            expect($rotatedToken)->not->toBe($principalToken);

            // Reset Sanctum auth cache between requests in same test process.
            app('auth')->forgetGuards();

            // Old token was revoked by rotation
            $this->withHeaders(['Authorization' => "Bearer {$principalToken}"])
                ->getJson("http://{$domain}/api/v1/auth/me")
                ->assertStatus(401);

            // New rotated token authenticates cleanly and revokes on logout
            $this->withHeaders(['Authorization' => "Bearer {$rotatedToken}"])
                ->postJson("http://{$domain}/api/v1/auth/logout")
                ->assertNoContent();

            app('auth')->forgetGuards();
            $this->withHeaders(['Authorization' => "Bearer {$rotatedToken}"])
                ->getJson("http://{$domain}/api/v1/auth/me")
                ->assertStatus(401);

            // 4. Web Panel 2FA enforcement middleware blocks privileged School Admin without confirmed 2FA
            //    while permitting Class Teacher without 2FA.
            $this->actingAs($adminNo2fa, 'web')
                ->get("http://{$domain}/admin")
                ->assertRedirect();

            app('auth')->forgetGuards();

            $this->actingAs($teacher, 'web')
                ->get("http://{$domain}/admin")
                ->assertOk();
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            if ($tenantIds !== []) {
                DB::connection('central')->table('tenant_feature_flags')->whereIn('tenant_id', $tenantIds)->delete();
                DB::connection('central')->table('tenant_migration_runs')->whereIn('tenant_id', $tenantIds)->delete();
                DB::connection('central')->table('domains')->whereIn('tenant_id', $tenantIds)->delete();
                DB::connection('central')->table('tenants')->whereIn('id', $tenantIds)->delete();
            }

            if ($dbs !== []) {
                $host = (string) config('database.connections.central.host', '127.0.0.1');
                $port = (string) config('database.connections.central.port', '3306');
                $user = (string) config('database.connections.central.username', 'erp_local');
                $pass = (string) config('database.connections.central.password', '');
                $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

                foreach ($dbs as $db) {
                    $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
                }
            }
        }
    });

});
