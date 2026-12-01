<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\GradingScale;
use App\Modules\Academic\Models\Tenant\PromotionRule;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Models\Tenant\SubjectGroup;
use App\Modules\Academic\Models\Tenant\SubjectGroupItem;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\GradingScaleService;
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
 * TenantDemoSeeder — Realistic Indian Institution Demo Dataset (Stages 5 & 6).
 *
 * Safeguard #3 (Stage 5): Strictly prohibited from running in production.
 * Safeguard #4 (Stage 6): 100% idempotent when invoked repeatedly.
 */
class TenantDemoSeeder extends Seeder
{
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
                'tenancy_db_name' => app()->environment('testing') ? 'erp_testing_vidya_bharati' : 'erp_tenant_vidya_bharati',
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

            $seededUsers = $this->seedDemoUsers($mainCampus, $juniorCampus);
            $principal = $seededUsers['principal'];

            $this->seedStage6AcademicStructure($mainCampus, $juniorCampus, $principal);
        } finally {
            tenancy()->end();
        }

        if ($this->command) {
            $this->command->info('TenantDemoSeeder (Stages 5 & 6): seeded Vidya Bharati Public School (MAIN & JUNIOR campuses, 9 RBAC accounts, Boards, Sessions 2025-26/2026-27, Nursery-Class 12, Sections, Subjects, SubjectGroups, CBSE 9-Point GradingScale, PromotionRules, Calendar & PeriodLock).');
        }
    }

    /**
     * @return array<string, User>
     */
    private function seedDemoUsers(Campus $mainCampus, Campus $juniorCampus): array
    {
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
        $byRole = [];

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
            $byRole[$entry['role']] = $user;
        }

        return $byRole;
    }

    private function seedStage6AcademicStructure(Campus $mainCampus, Campus $juniorCampus, User $principal): void
    {
        /** @var Board $cbse */
        $cbse = Board::query()->firstOrCreate(
            ['code' => 'CBSE'],
            [
                'name' => 'Central Board of Secondary Education',
                'board_type' => 'cbse',
                'is_active' => true,
            ],
        );

        Board::query()->firstOrCreate(
            ['code' => 'ICSE'],
            [
                'name' => 'Council for the Indian School Certificate Examinations',
                'board_type' => 'icse',
                'is_active' => true,
            ],
        );

        /** @var AcademicSession $session25 */
        $session25 = AcademicSession::query()->firstOrCreate(
            ['session_code' => '2025-26'],
            [
                'name' => 'Academic Session 2025–26',
                'starts_on' => '2025-04-01',
                'ends_on' => '2026-03-31',
                'is_current' => false,
                'is_locked' => false,
            ],
        );

        /** @var AcademicSession $session26 */
        $session26 = AcademicSession::query()->firstOrCreate(
            ['session_code' => '2026-27'],
            [
                'name' => 'Academic Session 2026–27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
                'is_locked' => false,
            ],
        );

        Term::query()->firstOrCreate(
            ['academic_session_id' => $session26->id, 'display_order' => 1],
            [
                'name' => 'Term 1 (Apr–Sep)',
                'term_type' => 'term',
                'starts_on' => '2026-04-01',
                'ends_on' => '2026-09-30',
                'is_locked' => false,
            ],
        );

        Term::query()->firstOrCreate(
            ['academic_session_id' => $session26->id, 'display_order' => 2],
            [
                'name' => 'Term 2 (Oct–Mar)',
                'term_type' => 'term',
                'starts_on' => '2026-10-01',
                'ends_on' => '2027-03-31',
                'is_locked' => false,
            ],
        );

        // Nursery - Class 12 AcademicUnits
        $unitSpecs = [
            ['code' => 'NUR', 'name' => 'Nursery', 'order' => 1, 'terminal' => false, 'campus' => $juniorCampus],
            ['code' => 'LKG', 'name' => 'LKG', 'order' => 2, 'terminal' => false, 'campus' => $juniorCampus],
            ['code' => 'UKG', 'name' => 'UKG', 'order' => 3, 'terminal' => false, 'campus' => $juniorCampus],
        ];
        for ($cls = 1; $cls <= 12; $cls++) {
            $unitSpecs[] = [
                'code' => "CLS-{$cls}",
                'name' => "Class {$cls}",
                'order' => $cls + 3,
                'terminal' => $cls === 12,
                'campus' => $cls <= 5 ? $juniorCampus : $mainCampus,
            ];
        }

        /** @var array<string, AcademicUnit> $unitsByCode */
        $unitsByCode = [];
        foreach ($unitSpecs as $spec) {
            /** @var AcademicUnit $unit */
            $unit = AcademicUnit::query()->firstOrCreate(
                ['code' => $spec['code']],
                [
                    'board_id' => $cbse->id,
                    'parent_unit_id' => null,
                    'unit_type' => 'class',
                    'name' => $spec['name'],
                    'display_order' => $spec['order'],
                    'is_terminal' => $spec['terminal'],
                ],
            );
            $unitsByCode[$spec['code']] = $unit;

            foreach (['A', 'B'] as $secName) {
                Section::query()->firstOrCreate(
                    [
                        'campus_id' => $spec['campus']->id,
                        'academic_session_id' => $session26->id,
                        'academic_unit_id' => $unit->id,
                        'name' => $secName,
                    ],
                    [
                        'capacity' => 40,
                        'is_active' => true,
                    ],
                );
            }
        }

        // Promotion Rules across Nursery -> Class 12
        for ($i = 0; $i < count($unitSpecs); $i++) {
            $fromUnit = $unitsByCode[$unitSpecs[$i]['code']];
            $toUnit = isset($unitSpecs[$i + 1]) ? $unitsByCode[$unitSpecs[$i + 1]['code']] : null;
            $autoPromote = $i < 5; // Nursery, LKG, UKG, Class 1, Class 2

            PromotionRule::query()->firstOrCreate(
                [
                    'academic_session_id' => $session26->id,
                    'from_academic_unit_id' => $fromUnit->id,
                ],
                [
                    'to_academic_unit_id' => $toUnit?->id,
                    'min_attendance_percentage' => '75.00',
                    'min_pass_percentage' => $autoPromote ? '0.00' : '33.00',
                    'is_auto_promote' => $autoPromote,
                ],
            );
        }

        // Core & Senior Secondary Subjects
        $subjectSpecs = [
            ['code' => 'ENG', 'name' => 'English Core', 'type' => 'language', 'theory' => true, 'practical' => false, 'credits' => '4.00'],
            ['code' => 'HIN', 'name' => 'Hindi Course A', 'type' => 'language', 'theory' => true, 'practical' => false, 'credits' => '4.00'],
            ['code' => 'MATH', 'name' => 'Mathematics', 'type' => 'core', 'theory' => true, 'practical' => false, 'credits' => '5.00'],
            ['code' => 'SCI', 'name' => 'Science', 'type' => 'core', 'theory' => true, 'practical' => true, 'credits' => '5.00'],
            ['code' => 'SST', 'name' => 'Social Science', 'type' => 'core', 'theory' => true, 'practical' => false, 'credits' => '4.00'],
            ['code' => 'PHY', 'name' => 'Physics', 'type' => 'core', 'theory' => true, 'practical' => true, 'credits' => '5.00'],
            ['code' => 'CHEM', 'name' => 'Chemistry', 'type' => 'core', 'theory' => true, 'practical' => true, 'credits' => '5.00'],
            ['code' => 'BIO', 'name' => 'Biology', 'type' => 'elective', 'theory' => true, 'practical' => true, 'credits' => '5.00'],
            ['code' => 'CS', 'name' => 'Computer Science', 'type' => 'elective', 'theory' => true, 'practical' => true, 'credits' => '4.00'],
            ['code' => 'ACC', 'name' => 'Accountancy', 'type' => 'core', 'theory' => true, 'practical' => true, 'credits' => '5.00'],
            ['code' => 'BST', 'name' => 'Business Studies', 'type' => 'core', 'theory' => true, 'practical' => false, 'credits' => '4.00'],
            ['code' => 'ECO', 'name' => 'Economics', 'type' => 'core', 'theory' => true, 'practical' => true, 'credits' => '4.00'],
            ['code' => 'ART', 'name' => 'Art & Craft Education', 'type' => 'co_scholastic', 'theory' => false, 'practical' => true, 'credits' => '2.00'],
        ];

        /** @var array<string, Subject> $subjectsByCode */
        $subjectsByCode = [];
        foreach ($subjectSpecs as $spec) {
            /** @var Subject $subject */
            $subject = Subject::query()->firstOrCreate(
                ['code' => $spec['code']],
                [
                    'board_id' => $cbse->id,
                    'name' => $spec['name'],
                    'subject_type' => $spec['type'],
                    'has_theory' => $spec['theory'],
                    'has_practical' => $spec['practical'],
                    'credit_hours' => $spec['credits'],
                    'is_active' => true,
                ],
            );
            $subjectsByCode[$spec['code']] = $subject;
        }

        // Subject Groups (Class 10 Core & Class 11-12 Streams)
        $groupDefs = [
            ['unit' => 'CLS-10', 'name' => 'Class 10 CBSE Core', 'stream' => 'CORE', 'subjects' => ['ENG', 'HIN', 'MATH', 'SCI', 'SST']],
            ['unit' => 'CLS-11', 'name' => 'Class 11 Science (PCM)', 'stream' => 'PCM', 'subjects' => ['ENG', 'MATH', 'PHY', 'CHEM', 'CS']],
            ['unit' => 'CLS-11', 'name' => 'Class 11 Science (PCB)', 'stream' => 'PCB', 'subjects' => ['ENG', 'PHY', 'CHEM', 'BIO']],
            ['unit' => 'CLS-11', 'name' => 'Class 11 Commerce', 'stream' => 'COMMERCE', 'subjects' => ['ENG', 'ACC', 'BST', 'ECO', 'MATH']],
        ];

        foreach ($groupDefs as $def) {
            /** @var SubjectGroup $group */
            $group = SubjectGroup::query()->firstOrCreate(
                [
                    'academic_unit_id' => $unitsByCode[$def['unit']]->id,
                    'name' => $def['name'],
                ],
                [
                    'board_id' => $cbse->id,
                    'stream_code' => $def['stream'],
                    'is_active' => true,
                ],
            );

            foreach ($def['subjects'] as $idx => $subjCode) {
                SubjectGroupItem::query()->firstOrCreate(
                    [
                        'subject_group_id' => $group->id,
                        'subject_id' => $subjectsByCode[$subjCode]->id,
                    ],
                    [
                        'is_mandatory' => $idx < 4,
                        'display_order' => $idx + 1,
                    ],
                );
            }
        }

        // CBSE 9-Point Grading Scale (idempotent via existence check)
        $existingScale = GradingScale::query()
            ->where('board_id', $cbse->id)
            ->where('name', 'CBSE 9-Point Scholastic Scale')
            ->first();

        if ($existingScale === null || !$existingScale->bands()->exists()) {
            /** @var GradingScaleService $gradingService */
            $gradingService = app(GradingScaleService::class);
            $gradingService->saveScaleWithBands(
                scaleAttributes: [
                    'board_id' => $cbse->id,
                    'name' => 'CBSE 9-Point Scholastic Scale',
                    'scale_type' => 'percentage_grade',
                    'is_default' => true,
                    'is_active' => true,
                ],
                bands: [
                    ['min_percentage' => '91.00', 'max_percentage' => '100.00', 'grade_label' => 'A1', 'grade_point' => '10.00', 'is_passing' => true, 'remark' => 'Outstanding'],
                    ['min_percentage' => '81.00', 'max_percentage' => '90.99', 'grade_label' => 'A2', 'grade_point' => '9.00', 'is_passing' => true, 'remark' => 'Excellent'],
                    ['min_percentage' => '71.00', 'max_percentage' => '80.99', 'grade_label' => 'B1', 'grade_point' => '8.00', 'is_passing' => true, 'remark' => 'Very Good'],
                    ['min_percentage' => '61.00', 'max_percentage' => '70.99', 'grade_label' => 'B2', 'grade_point' => '7.00', 'is_passing' => true, 'remark' => 'Good'],
                    ['min_percentage' => '51.00', 'max_percentage' => '60.99', 'grade_label' => 'C1', 'grade_point' => '6.00', 'is_passing' => true, 'remark' => 'Above Average'],
                    ['min_percentage' => '41.00', 'max_percentage' => '50.99', 'grade_label' => 'C2', 'grade_point' => '5.00', 'is_passing' => true, 'remark' => 'Average'],
                    ['min_percentage' => '33.00', 'max_percentage' => '40.99', 'grade_label' => 'D', 'grade_point' => '4.00', 'is_passing' => true, 'remark' => 'Marginal Pass'],
                    ['min_percentage' => '21.00', 'max_percentage' => '32.99', 'grade_label' => 'E1', 'grade_point' => '0.00', 'is_passing' => false, 'remark' => 'Needs Improvement'],
                    ['min_percentage' => '0.00', 'max_percentage' => '20.99', 'grade_label' => 'E2', 'grade_point' => '0.00', 'is_passing' => false, 'remark' => 'Needs Improvement'],
                ],
                existingScale: $existingScale,
            );
        }

        // Academic Calendar Events (2026-27)
        $events = [
            ['campus_id' => null, 'title' => 'Independence Day Celebration', 'event_type' => 'holiday', 'starts_on' => '2026-08-15', 'ends_on' => '2026-08-15', 'instructional' => false],
            ['campus_id' => null, 'title' => 'Half-Yearly Examination Window', 'event_type' => 'exam_window', 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-26', 'instructional' => true],
            ['campus_id' => $mainCampus->id, 'title' => 'Term 1 PTM (Main Campus)', 'event_type' => 'ptm', 'starts_on' => '2026-10-10', 'ends_on' => '2026-10-10', 'instructional' => false],
            ['campus_id' => $juniorCampus->id, 'title' => 'Term 1 PTM (Junior Wing)', 'event_type' => 'ptm', 'starts_on' => '2026-10-17', 'ends_on' => '2026-10-17', 'instructional' => false],
            ['campus_id' => null, 'title' => 'Diwali Autumn Break', 'event_type' => 'vacation', 'starts_on' => '2026-11-06', 'ends_on' => '2026-11-11', 'instructional' => false],
            ['campus_id' => null, 'title' => 'Republic Day', 'event_type' => 'holiday', 'starts_on' => '2027-01-26', 'ends_on' => '2027-01-26', 'instructional' => false],
            ['campus_id' => null, 'title' => 'Holi Break', 'event_type' => 'holiday', 'starts_on' => '2027-03-23', 'ends_on' => '2027-03-24', 'instructional' => false],
        ];

        foreach ($events as $event) {
            AcademicCalendarEvent::query()->firstOrCreate(
                [
                    'academic_session_id' => $session26->id,
                    'campus_id' => $event['campus_id'],
                    'title' => $event['title'],
                ],
                [
                    'event_type' => $event['event_type'],
                    'starts_on' => $event['starts_on'],
                    'ends_on' => $event['ends_on'],
                    'is_instructional_day' => $event['instructional'],
                ],
            );
        }

        // Closed reference session 2025-26 lock (idempotent check prevents duplicate locks)
        $lockExists = AcademicPeriodLock::query()
            ->where('academic_session_id', $session25->id)
            ->where('lock_scope', AcademicPeriodLock::SCOPE_SESSION_ALL)
            ->whereNull('campus_id')
            ->whereNull('term_id')
            ->exists();

        if (!$lockExists) {
            /** @var AcademicLockService $lockService */
            $lockService = app(AcademicLockService::class);
            $lockService->lock(
                sessionId: (int) $session25->id,
                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                actorUserId: (int) $principal->id,
                actorRole: 'principal',
            );
        }
    }
}
