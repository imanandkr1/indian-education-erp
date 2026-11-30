<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\IAM\Models\Central\PlatformPermission;
use App\Modules\IAM\Models\Central\PlatformRole;
use Illuminate\Database\Seeder;

/**
 * Seeds Central Control Plane Spatie RBAC (`platform_*` tables on `central` DB).
 */
class PlatformRbacSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const PERMISSIONS = [
        'platform.organisations.view',
        'platform.organisations.manage',
        'platform.tenants.view',
        'platform.tenants.manage',
        'platform.plans.manage',
        'platform.webhooks.manage',
        'platform.credits.allocate',
        'platform.break_glass.issue',
        'platform.audit_logs.view',
        'platform.audit_logs.export',
        'platform.migrations.run',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            PlatformPermission::findOrCreate($permission, 'platform');
        }

        $superAdmin = PlatformRole::findOrCreate('super_admin', 'platform');
        $superAdmin->syncPermissions(
            PlatformPermission::on('central')->where('guard_name', 'platform')->get()
        );
    }
}
