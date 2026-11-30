<?php

declare(strict_types=1);

use App\Modules\IAM\Events\SensitivePiiRevealed;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Support\Security\BlindIndexService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Deterministic HMAC-SHA256 Blind Index & Audited PII Reveal Tests.
 *
 * Run: php artisan test --filter=BlindIndexAndPiiRevealTest
 */
describe('BlindIndexService', function () {

    it('generates deterministic v1:<hex> and 64-char hex digests independent of case or whitespace', function () {
        /** @var BlindIndexService $service */
        $service = app(BlindIndexService::class);

        $tagged1 = $service->generate('  ABCDE1234F  ');
        $tagged2 = $service->generate('abcde1234f');

        expect($tagged1)->toStartWith('v1:');
        expect($tagged1)->toBe($tagged2);
        expect(strlen($tagged1))->toBe(67);

        $hex1 = $service->generateHex(' 123456789012 ');
        $hex2 = $service->generateHex('123456789012');
        expect(strlen($hex1))->toBe(64);
        expect($hex1)->toBe($hex2);

        expect($service->matches('abcde1234f', $tagged1))->toBeTrue();
        expect($service->matches('123456789012', $hex1))->toBeTrue();
        expect($service->matches('WRONG1234X', $tagged1))->toBeFalse();
    });

    it('rejects empty inputs cleanly', function () {
        /** @var BlindIndexService $service */
        $service = app(BlindIndexService::class);

        expect(fn () => $service->generate('   '))->toThrow(InvalidArgumentException::class);
    });

});

describe('PiiRevealService', function () {

    it('masks PII by default, blocks unauthorized reveals, requires reason, and audits authorized reveals without plaintext logging', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_pii_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'PII School '.$suffix,
                'slug' => 'pii-'.$suffix,
                'domain' => "pii-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $subjectTeacher = User::query()->create([
                'name' => 'Subject Teacher',
                'email' => 'st@pii.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $subjectTeacher->assignRole('subject_teacher');

            $schoolAdmin = User::query()->create([
                'name' => 'School Admin',
                'email' => 'sa@pii.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $schoolAdmin->assignRole('school_admin');

            /** @var PiiRevealService $revealService */
            $revealService = app(PiiRevealService::class);

            expect($revealService->maskValue('apaar_id', '987654321012'))->toBe('XXXXXXXX1012');
            expect($revealService->maskValue('phone', '+919876543210'))->toBe('•••••••••3210');

            // 1. Subject Teacher is denied from revealing PAN or guardian phone.
            expect(fn () => $revealService->reveal(
                actor: $subjectTeacher,
                subjectType: User::class,
                subjectId: 101,
                fieldName: 'pan_number',
                rawValue: 'ABCDE1234F',
                revealReason: 'Attempting unauthorized read',
            ))->toThrow(AuthorizationException::class);

            // 2. Blank reveal_reason is rejected even for authorized roles.
            expect(fn () => $revealService->reveal(
                actor: $schoolAdmin,
                subjectType: User::class,
                subjectId: 101,
                fieldName: 'apaar_id',
                rawValue: '987654321012',
                revealReason: '   ',
            ))->toThrow(InvalidArgumentException::class);

            // 3. Authorized School Admin reveal succeeds, fires event, and logs SHA-256 audit row without plaintext value.
            Event::fake([SensitivePiiRevealed::class]);
            $rawApaar = $revealService->reveal(
                actor: $schoolAdmin,
                subjectType: User::class,
                subjectId: 101,
                fieldName: 'apaar_id',
                rawValue: '987654321012',
                revealReason: 'CBSE LOC verification',
            );

            expect($rawApaar)->toBe('987654321012');
            Event::assertDispatched(SensitivePiiRevealed::class);

            $audit = AuditLog::query()->where('event_type', 'sensitive_pii_revealed')->first();
            expect($audit)->not->toBeNull();
            expect($audit->payload_json['field_name'])->toBe('apaar_id');
            expect($audit->payload_json['reveal_reason'])->toBe('CBSE LOC verification');
            expect(json_encode($audit->payload_json))->not->toContain('987654321012');

            tenancy()->end();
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
