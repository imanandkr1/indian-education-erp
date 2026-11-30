<?php

declare(strict_types=1);

use App\Modules\IAM\Exceptions\BreakGlassAuthorizationException;
use App\Modules\IAM\Models\Central\BreakGlassToken;
use App\Modules\IAM\Models\Central\PlatformAuditLog;
use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Services\BreakGlassService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use Database\Seeders\PlatformRbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Audited Break-Glass Access & Central RBAC Isolation Tests (Safeguards #2 & #3).
 *
 * Run: php artisan test --filter=BreakGlassAccessTest
 */
describe('Break-Glass Super Admin Governance', function () {

    it('hashes Break-Glass tokens, writes dual Central+Tenant SHA-256 audit logs, and keeps PlatformUser RBAC pinned to Central DB', function () {
        $tenantIds = [];
        $dbs = [];
        $platformUserId = null;

        try {
            (new PlatformRbacSeeder)->run();

            $platformUser = PlatformUser::on('central')->create([
                'name' => 'Break Glass Operator',
                'email' => 'bg-'.strtolower(Str::random(6)).'@erp.test',
                'password' => Hash::make('Secret@123'),
                'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
                'two_factor_confirmed_at' => now(),
                'is_active' => true,
            ]);
            $platformUser->assignRole('super_admin');
            $platformUserId = $platformUser->id;

            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_bg_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Break Glass School '.$suffix,
                'slug' => 'bg-'.$suffix,
                'domain' => "bg-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            /** @var BreakGlassService $bg */
            $bg = app(BreakGlassService::class);

            // Reject invalid TTL (> 60 minutes) and blank ticket/reason.
            expect(fn () => $bg->issue($platformUser, $tenant->id, 'TKT-1', 'reason', 61))
                ->toThrow(BreakGlassAuthorizationException::class);
            expect(fn () => $bg->issue($platformUser, $tenant->id, '', 'reason', 30))
                ->toThrow(BreakGlassAuthorizationException::class);

            $issued = $bg->issue(
                platformUser: $platformUser,
                tenantId: $tenant->id,
                ticketRef: 'INC-2026-4091',
                reason: 'Investigate stuck webhook routing on sandbox',
                ttlMinutes: 45,
            );

            $plainToken = $issued['plain_token'];
            /** @var BreakGlassToken $tokenRecord */
            $tokenRecord = $issued['token'];

            // Safeguard #3: Token stored strictly SHA-256 hashed, never plaintext.
            expect($tokenRecord->token_hash)->toBe(hash('sha256', $plainToken));
            expect($tokenRecord->token_hash)->not->toBe($plainToken);

            // Safeguard #3: Central platform_audit_logs recorded platform_user_id & ticket_ref.
            $centralAudit = PlatformAuditLog::on('central')
                ->where('target_tenant_id', $tenant->id)
                ->where('event_type', 'break_glass_access_granted')
                ->first();
            expect($centralAudit)->not->toBeNull();
            expect((int) $centralAudit->platform_user_id)->toBe($platformUser->id);
            expect($centralAudit->payload_json['ticket_ref'])->toBe('INC-2026-4091');

            // Target Tenant audit_logs also recorded immutable linked entry + break_glass_actor_id.
            tenancy()->initialize($tenant);

            $tenantAudit = AuditLog::query()
                ->where('event_type', 'break_glass_access_granted')
                ->where('break_glass_actor_id', $platformUser->id)
                ->first();
            expect($tenantAudit)->not->toBeNull();
            expect($tenantAudit->payload_json['ticket_ref'])->toBe('INC-2026-4091');

            // Safeguard #2: Even while Tenant context is active, PlatformUser RBAC stays pinned to `central` (`platform_*`).
            expect($platformUser->fresh()->hasRole('super_admin'))->toBeTrue();
            expect($platformUser->fresh()->hasPermissionTo('platform.tenants.manage'))->toBeTrue();

            tenancy()->end();

            // Token bound strictly to exact user + tenant, and revocation takes immediate effect.
            $validated = $bg->validateToken($plainToken, $platformUser->id, $tenant->id);
            expect($validated->id)->toBe($tokenRecord->id);

            expect(fn () => $bg->validateToken($plainToken, $platformUser->id + 999, $tenant->id))
                ->toThrow(BreakGlassAuthorizationException::class);

            $bg->revoke($tokenRecord, $platformUser, 'Incident resolved');
            expect(fn () => $bg->validateToken($plainToken, $platformUser->id, $tenant->id))
                ->toThrow(BreakGlassAuthorizationException::class);
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            if ($platformUserId !== null) {
                DB::connection('central')->table('platform_break_glass_tokens')->where('platform_user_id', $platformUserId)->delete();
                DB::connection('central')->table('platform_audit_logs')->where('platform_user_id', $platformUserId)->delete();
                DB::connection('central')->table('platform_model_has_roles')->where('model_id', $platformUserId)->delete();
                DB::connection('central')->table('platform_users')->where('id', $platformUserId)->delete();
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
