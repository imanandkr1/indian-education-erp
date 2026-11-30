<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Central\PlatformRole;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\AuditLog;
use App\Modules\IAM\Models\Tenant\TenantRole;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use App\Support\Tenancy\ActiveCampusContext;
use Database\Seeders\PlatformRbacSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TenantDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * RBAC Role-Permission Matrix, Campus Switcher & Seeder Guard Tests.
 *
 * Run: php artisan test --filter=RolePermissionMatrixTest
 */
describe('RBAC Matrix, Campus Switcher & Production Seeder Guard', function () {

    it('seeds all 9 canonical Tenant roles + Central super_admin, enforces Policies & CampusSwitcher, and guards TenantDemoSeeder in production', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            // Safeguard #3: Production guard on TenantDemoSeeder
            app()->detectEnvironment(fn (): string => 'production');
            expect(fn () => (new TenantDemoSeeder)->run())
                ->toThrow(RuntimeException::class, 'production');
        } finally {
            app()->detectEnvironment(fn (): string => 'testing');
        }

        try {
            (new PlatformRbacSeeder)->run();
            expect(PlatformRole::on('central')->where('name', 'super_admin')->exists())->toBeTrue();

            $suffix = strtolower(Str::random(6));
            $dbName = 'erp_rbac_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'RBAC School '.$suffix,
                'slug' => 'rbac-'.$suffix,
                'domain' => "rbac-{$suffix}.erp.test",
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            foreach (array_keys(RolePermissionSeeder::ROLE_PERMISSION_MATRIX) as $roleName) {
                expect(TenantRole::query()->where('name', $roleName)->exists())->toBeTrue();
            }

            $institution = Institution::query()->firstOrFail();
            $mainCampus = Campus::query()->where('code', 'MAIN')->firstOrFail();
            $juniorCampus = Campus::query()->create([
                'institution_id' => $institution->id,
                'code' => 'JUNIOR',
                'name' => 'Junior Wing',
                'is_primary' => false,
                'is_active' => true,
            ]);
            $disabledCampus = Campus::query()->create([
                'institution_id' => $institution->id,
                'code' => 'CLOSED',
                'name' => 'Archived Campus',
                'is_primary' => false,
                'is_active' => false,
            ]);

            $accountant = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Accountant',
                'email' => 'acc@rbac.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $accountant->assignRole('accountant');

            $principal = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Principal',
                'email' => 'prin@rbac.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $principal->assignRole('principal');

            $teacher = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Teacher',
                'email' => 'tchr@rbac.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $teacher->assignRole('class_teacher');

            // Policy assertions aligned with docs/05-role-permission-matrix.md
            expect($accountant->can('create', Campus::class))->toBeFalse();
            expect($principal->can('viewAny', AuditLog::class))->toBeTrue();
            expect($principal->can('delete', AuditLog::class))->toBeFalse();
            expect($teacher->can('viewAny', ApprovalRequest::class))->toBeFalse();
            expect($principal->can('viewAny', ApprovalRequest::class))->toBeTrue();

            // Campus Switcher scoping assertions
            /** @var ActiveCampusContext $campusContext */
            $campusContext = app(ActiveCampusContext::class);
            expect($campusContext->getActiveCampusId($principal))->toBe($mainCampus->id);
            expect($campusContext->setActiveCampusId($juniorCampus->id, $principal))->toBeTrue();
            expect($campusContext->getActiveCampusId($principal))->toBe($juniorCampus->id);
            expect($campusContext->setActiveCampusId($disabledCampus->id, $principal))->toBeFalse();

            // Class teacher scoped only to assigned default campus unless explicitly granted Junior
            expect($campusContext->setActiveCampusId($juniorCampus->id, $teacher))->toBeFalse();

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
