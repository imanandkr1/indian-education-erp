<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Organisation;
use App\Modules\Platform\Models\Central\SubscriptionPlan;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FAQRCode\Google2FA;
use RuntimeException;

/**
 * TenantDemoSeeder — Stage 5 Realistic Indian Foundation Data.
 *
 * Safeguard #3: Strictly prohibited from executing in production environments.
 */
class TenantDemoSeeder extends Seeder
{
    /**
     * Local/testing deterministic Base32 secret (never used in production).
     */
    private const DEV_TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('TenantDemoSeeder is strictly blocked from running in production.');
        }

        (new PlatformRbacSeeder)->run();

        $organisation = Organisation::on('central')->firstOrCreate(
            ['code' => 'VIDYA'],
            [
                'name' => 'Vidya Bharati Educational Trust',
                'legal_type' => 'trust',
                'contact_email' => 'trust@vidyabharati.erp.test',
                'is_active' => true,
            ],
        );

        SubscriptionPlan::on('central')->firstOrCreate(
            ['code' => 'PILOT-2000'],
            [
                'name' => 'School Standard Pilot (2,000 Students)',
                'billing_cycle' => 'annual',
                'base_price_paisa' => 12000000,
                'per_student_paisa' => 25000,
                'max_students' => 2000,
                'included_modules_json' => ['platform', 'iam', 'academics', 'admissions', 'attendance', 'finance'],
                'is_active' => true,
            ],
        );

        /** @var PlatformUser $superAdmin */
        $superAdmin = PlatformUser::on('central')->firstOrCreate(
            ['email' => 'superadmin@erp.test'],
            [
                'name' => 'Platform Super Admin',
                'password' => Hash::make('DemoPass@2026!'),
                'two_factor_secret' => self::DEV_TOTP_SECRET,
                'two_factor_confirmed_at' => now(),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $superAdmin->assignRole('super_admin');

        $tenant = Tenant::on('central')->where('slug', 'vidya-bharati')->first();

        if (!$tenant) {
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Vidya Bharati Public School',
                'slug' => 'vidya-bharati',
                'domain' => 'vidya.erp.test',
                'organisation_id' => $organisation->id,
                'tenancy_mode' => 'saas',
                'is_demo_sandbox' => true,
                'tenancy_db_name' => 'erp_tenant_vidya_bharati',
                'udise_code' => '07010100101',
                'primary_campus_name' => 'Main Campus',
                'primary_campus_code' => 'MAIN',
            ]);
        }

        tenancy()->initialize($tenant);

        try {
            (new RolePermissionSeeder)->run();

            /** @var Institution $institution */
            $institution = Institution::query()->firstOrCreate(
                ['name' => 'Vidya Bharati Public School'],
                [
                    'udise_code' => '07010100101',
                    'affiliation_code' => 'CBSE-2730011',
                    'timezone' => 'Asia/Kolkata',
                    'default_locale' => 'en',
                ],
            );

            $mainCampus = Campus::query()->firstOrCreate(
                ['code' => 'MAIN'],
                [
                    'institution_id' => $institution->id,
                    'name' => 'Main Campus',
                    'address' => 'Sector 14, Rohini, New Delhi',
                    'is_primary' => true,
                    'is_active' => true,
                ],
            );

            $juniorCampus = Campus::query()->firstOrCreate(
                ['code' => 'JUNIOR'],
                [
                    'institution_id' => $institution->id,
                    'name' => 'Junior Wing',
                    'address' => 'Sector 15, Rohini, New Delhi',
                    'is_primary' => false,
                    'is_active' => true,
                ],
            );

            $demoUsers = [
                ['email' => 'orgadmin@vidya.erp.test', 'phone' => '9811000001', 'name' => 'Raghavendra Kulkarni', 'role' => 'organisation_admin', '2fa' => true, 'campus' => $mainCampus->id],
                ['email' => 'admin@vidya.erp.test', 'phone' => '9811000002', 'name' => 'Meenakshi Iyer', 'role' => 'school_admin', '2fa' => true, 'campus' => $mainCampus->id],
                ['email' => 'principal@vidya.erp.test', 'phone' => '9811000003', 'name' => 'Dr. Arvind Deshmukh', 'role' => 'principal', '2fa' => true, 'campus' => $mainCampus->id],
                ['email' => 'coordinator@vidya.erp.test', 'phone' => '9811000004', 'name' => 'Sunita Joshi', 'role' => 'academic_coordinator', '2fa' => false, 'campus' => $mainCampus->id],
                ['email' => 'accountant@vidya.erp.test', 'phone' => '9811000005', 'name' => 'Rameshwar Gupta', 'role' => 'accountant', '2fa' => true, 'campus' => $mainCampus->id],
                ['email' => 'classteacher@vidya.erp.test', 'phone' => '9811000006', 'name' => 'Priya Nair', 'role' => 'class_teacher', '2fa' => false, 'campus' => $mainCampus->id],
                ['email' => 'teacher@vidya.erp.test', 'phone' => '9811000007', 'name' => 'Vikramaditya Rao', 'role' => 'subject_teacher', '2fa' => false, 'campus' => $juniorCampus->id],
                ['email' => 'guardian@vidya.erp.test', 'phone' => '9811000008', 'name' => 'Rajesh Sharma', 'role' => 'guardian', '2fa' => false, 'campus' => $mainCampus->id],
                ['email' => 'student@vidya.erp.test', 'phone' => '9811000009', 'name' => 'Aarav Sharma', 'role' => 'student', '2fa' => false, 'campus' => $mainCampus->id],
            ];

            $google2FA = app(Google2FA::class);
            $totpSecret = strlen(self::DEV_TOTP_SECRET) >= 16 ? self::DEV_TOTP_SECRET : $google2FA->generateSecretKey(16);

            foreach ($demoUsers as $entry) {
                /** @var User $user */
                $user = User::query()->firstOrCreate(
                    ['email' => $entry['email']],
                    [
                        'default_campus_id' => $entry['campus'],
                        'name' => $entry['name'],
                        'phone' => $entry['phone'],
                        'password' => Hash::make('DemoPass@2026!'),
                        'two_factor_secret' => $entry['2fa'] ? $totpSecret : null,
                        'two_factor_confirmed_at' => $entry['2fa'] ? now() : null,
                        'is_active' => true,
                        'email_verified_at' => now(),
                    ],
                );

                $user->syncRoles([$entry['role']]);
                $user->campuses()->syncWithoutDetaching([$mainCampus->id, $juniorCampus->id]);
            }
        } finally {
            tenancy()->end();
        }

        if ($this->command) {
            $this->command->info('TenantDemoSeeder (Stage 5): seeded Central Platform + Vidya Bharati Public School (MAIN & JUNIOR campuses + 9 RBAC role accounts).');
        }
    }
}
