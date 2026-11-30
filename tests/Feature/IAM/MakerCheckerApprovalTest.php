<?php

declare(strict_types=1);

use App\Modules\IAM\Contracts\ApprovalActionHandler;
use App\Modules\IAM\Events\ApprovalDecided;
use App\Modules\IAM\Exceptions\SelfApprovalException;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ApprovalService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Maker-Checker Approval Engine Tests (Service + MySQL CHECK Constraint).
 *
 * Run: php artisan test --filter=MakerCheckerApprovalTest
 */
describe('Maker-Checker Approval Engine', function () {

    it('blocks self-approval in ApprovalService and at the MySQL CHECK constraint level', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_mc_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'MC School '.$suffix,
                'slug' => 'mc-'.$suffix,
                'domain' => "mc-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $maker = User::query()->create([
                'name' => 'Accountant Maker',
                'email' => 'maker@mc.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            // Even if maker was erroneously given principal + accountant roles, self-approval must fail.
            $maker->assignRole(['accountant', 'principal']);

            $checker = User::query()->create([
                'name' => 'Principal Checker',
                'email' => 'checker@mc.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $checker->assignRole('principal');

            /** @var ApprovalService $service */
            $service = app(ApprovalService::class);
            $handler = new class implements ApprovalActionHandler
            {
                public static bool $executed = false;

                public function handleApproved(ApprovalRequest $approvalRequest, User $checker): void
                {
                    self::$executed = true;
                }
            };
            $service->registerHandler('concession_waiver', get_class($handler));

            $request = $service->submit(
                maker: $maker,
                approvableType: User::class,
                approvableId: $maker->id,
                actionType: 'concession_waiver',
                payload: ['discount_paisa' => 50000],
                makerReason: 'Sibling scholarship request',
            );

            // 1. Self-approval blocked in service layer
            expect(fn () => $service->approve($request, $maker, 'Approving my own request'))
                ->toThrow(SelfApprovalException::class);

            // 2. Self-approval blocked at MySQL 8 CHECK constraint level even bypassing Eloquent service
            expect(fn () => DB::connection('tenant')
                ->table('approval_requests')
                ->where('id', $request->id)
                ->update(['checker_user_id' => $maker->id]))
                ->toThrow(QueryException::class);

            // 3. Distinct authorized checker approves cleanly & dispatches event + writes AuditLog
            Event::fake([ApprovalDecided::class]);
            $approved = $service->approve($request, $checker, 'Verified supporting income certificate');

            expect($approved->status)->toBe(ApprovalRequest::STATUS_APPROVED);
            expect($approved->checker_user_id)->toBe($checker->id);
            Event::assertDispatched(ApprovalDecided::class);

            expect(AuditLog::query()->where('event_type', 'approval_request_approved')->count())->toBe(1);
            expect(AuditLog::query()->where('event_type', 'approval_request_submitted')->count())->toBe(1);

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
