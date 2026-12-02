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
use App\Modules\IAM\Models\Tenant\ParentalConsent;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ConsentService;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Central\Organisation;
use App\Modules\Platform\Models\Central\SubscriptionPlan;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use App\Modules\Platform\Services\TenantSettingService;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Models\Tenant\StaffQualification;
use App\Modules\Staff\Models\Tenant\StaffSubjectAllocation;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Modules\Staff\Services\StaffDirectoryService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Actions\IssueCertificateAction;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\TimetableAttendance\Actions\AssignSubstituteAction;
use App\Modules\TimetableAttendance\Actions\DecideStaffLeaveAction;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Actions\SubmitStaffLeaveAction;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Services\TimetableService;
use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\PdfRendererInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\PortableVisibilityConverter;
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
            $this->seedStage7StaffAndStudents($mainCampus, $juniorCampus, $seededUsers);
            $this->seedStage8TimetableAndAttendance($mainCampus, $juniorCampus, $seededUsers);
        } finally {
            tenancy()->end();
        }

        if ($this->command) {
            $this->command->info('TenantDemoSeeder (Stages 5, 6, 7 & 8): seeded Vidya Bharati Public School (MAIN & JUNIOR campuses, 9 RBAC accounts, Boards, Sessions 2025-26/2026-27, Nursery-Class 12, Sections, Subjects, SubjectGroups, CBSE 9-Point GradingScale, PromotionRules, Calendar & PeriodLock, 8 Staff + 4 Departments, 30 Students across sibling families, Bilingual Certificates, Configurable Bell Schedules & Substitute Rules, Clash-Free Timetable Slots, Approved Staff Leave & Substitution, Daily Student Attendance Registers).');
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

    /**
     * @param  array<string, User>  $seededUsers
     */
    private function seedStage7StaffAndStudents(Campus $mainCampus, Campus $juniorCampus, array $seededUsers): void
    {
        $principal = $seededUsers['principal'];
        $admin = $seededUsers['school_admin'];

        /** @var AcademicSession $session25 */
        $session25 = AcademicSession::query()->where('session_code', '2025-26')->firstOrFail();
        /** @var AcademicSession $session26 */
        $session26 = AcademicSession::query()->where('session_code', '2026-27')->firstOrFail();

        $departments = [
            ['code' => 'ACAD-PRI', 'name' => 'Primary & Junior Wing', 'campus_id' => $juniorCampus->id],
            ['code' => 'ACAD-SEC', 'name' => 'Secondary & Senior Wing', 'campus_id' => $mainCampus->id],
            ['code' => 'SCI-LAB', 'name' => 'Sciences & Laboratories', 'campus_id' => $mainCampus->id],
            ['code' => 'ADMIN-FIN', 'name' => 'Administration & Finance', 'campus_id' => null],
        ];

        /** @var array<string, StaffDepartment> $deptsByCode */
        $deptsByCode = [];
        foreach ($departments as $deptDef) {
            /** @var StaffDepartment $dept */
            $dept = StaffDepartment::query()->firstOrCreate(
                ['code' => $deptDef['code']],
                [
                    'campus_id' => $deptDef['campus_id'],
                    'name' => $deptDef['name'],
                    'is_active' => true,
                ],
            );
            $deptsByCode[$deptDef['code']] = $dept;
        }

        /** @var StaffDirectoryService $staffService */
        $staffService = app(StaffDirectoryService::class);

        $staffSpecs = [
            [
                'staff_code' => 'STF-2026-001',
                'full_name' => 'Dr. Arvind Deshmukh',
                'designation' => 'Principal',
                'staff_category' => 'teaching',
                'campus' => $mainCampus->id,
                'dept' => 'ADMIN-FIN',
                'user_id' => $principal->id,
                'phone' => '9811000003',
                'email' => 'principal@vidya.erp.test',
                'pan' => 'ABCPD1101A',
                'bank' => '300100200101',
                'ifsc' => 'SBIN0001421',
                'base' => 9500000,
                'allow' => 2500000,
                'qual' => ['degree' => 'Ph.D. Education Leadership', 'institution' => 'University of Delhi', 'year' => 2012],
            ],
            [
                'staff_code' => 'STF-2026-002',
                'full_name' => 'Priya Nair',
                'designation' => 'PGT English & Class Teacher',
                'staff_category' => 'teaching',
                'campus' => $mainCampus->id,
                'dept' => 'ACAD-SEC',
                'user_id' => $seededUsers['class_teacher']->id,
                'phone' => '9811000006',
                'email' => 'classteacher@vidya.erp.test',
                'pan' => 'ABCPN2202B',
                'bank' => '300100200102',
                'ifsc' => 'SBIN0001421',
                'base' => 5800000,
                'allow' => 1200000,
                'qual' => ['degree' => 'M.A. English, B.Ed.', 'institution' => 'Jamia Millia Islamia', 'year' => 2016],
            ],
            [
                'staff_code' => 'STF-2026-003',
                'full_name' => 'Vikramaditya Rao',
                'designation' => 'PRT Mathematics & Junior Class Teacher',
                'staff_category' => 'teaching',
                'campus' => $juniorCampus->id,
                'dept' => 'ACAD-PRI',
                'user_id' => $seededUsers['subject_teacher']->id,
                'phone' => '9811000007',
                'email' => 'teacher@vidya.erp.test',
                'pan' => 'ABCPR3303C',
                'bank' => '300100200103',
                'ifsc' => 'SBIN0001421',
                'base' => 4500000,
                'allow' => 950000,
                'qual' => ['degree' => 'B.Sc. Mathematics, D.El.Ed.', 'institution' => 'SCERT Delhi', 'year' => 2018],
            ],
            [
                'staff_code' => 'STF-2026-004',
                'full_name' => 'Sunita Joshi',
                'designation' => 'Academic Coordinator',
                'staff_category' => 'teaching',
                'campus' => $mainCampus->id,
                'dept' => 'ACAD-SEC',
                'user_id' => $seededUsers['academic_coordinator']->id,
                'phone' => '9811000004',
                'email' => 'coordinator@vidya.erp.test',
                'pan' => 'ABCPJ4404D',
                'bank' => '300100200104',
                'ifsc' => 'SBIN0001421',
                'base' => 6800000,
                'allow' => 1500000,
                'qual' => ['degree' => 'M.Sc., M.Ed.', 'institution' => 'NCERT RIE Ajmer', 'year' => 2014],
            ],
            [
                'staff_code' => 'STF-2026-005',
                'full_name' => 'Rameshwar Gupta',
                'designation' => 'Senior Bursar & Accountant',
                'staff_category' => 'non_teaching',
                'campus' => $mainCampus->id,
                'dept' => 'ADMIN-FIN',
                'user_id' => $seededUsers['accountant']->id,
                'phone' => '9811000005',
                'email' => 'accountant@vidya.erp.test',
                'pan' => 'ABCPG5505E',
                'bank' => '300100200105',
                'ifsc' => 'SBIN0001421',
                'base' => 5400000,
                'allow' => 1100000,
                'qual' => ['degree' => 'M.Com., CA Inter', 'institution' => 'SRCC Delhi University', 'year' => 2015],
            ],
            [
                'staff_code' => 'STF-2026-006',
                'full_name' => 'Dr. Kavita Kulkarni',
                'designation' => 'PGT Physics',
                'staff_category' => 'teaching',
                'campus' => $mainCampus->id,
                'dept' => 'SCI-LAB',
                'user_id' => null,
                'phone' => '9811000016',
                'email' => 'kavita.kulkarni@vidya.erp.test',
                'pan' => 'ABCPK6606F',
                'bank' => '300100200106',
                'ifsc' => 'HDFC0000482',
                'base' => 6200000,
                'allow' => 1400000,
                'qual' => ['degree' => 'Ph.D. Physics, B.Ed.', 'institution' => 'SPPU Pune', 'year' => 2017],
            ],
            [
                'staff_code' => 'STF-2026-007',
                'full_name' => 'Suresh Verma',
                'designation' => 'TGT Mathematics',
                'staff_category' => 'teaching',
                'campus' => $mainCampus->id,
                'dept' => 'ACAD-SEC',
                'user_id' => null,
                'phone' => '9811000017',
                'email' => 'suresh.verma@vidya.erp.test',
                'pan' => 'ABCPV7707G',
                'bank' => '300100200107',
                'ifsc' => 'HDFC0000482',
                'base' => 5200000,
                'allow' => 1000000,
                'qual' => ['degree' => 'M.Sc. Mathematics, B.Ed.', 'institution' => 'BHU Varanasi', 'year' => 2019],
            ],
            [
                'staff_code' => 'STF-2026-008',
                'full_name' => 'Anjali Bose',
                'designation' => 'PRT Primary English',
                'staff_category' => 'teaching',
                'campus' => $juniorCampus->id,
                'dept' => 'ACAD-PRI',
                'user_id' => null,
                'phone' => '9811000018',
                'email' => 'anjali.bose@vidya.erp.test',
                'pan' => 'ABCPB8808H',
                'bank' => '300100200108',
                'ifsc' => 'ICIC0000721',
                'base' => 4200000,
                'allow' => 800000,
                'qual' => ['degree' => 'B.A. Honours, B.Ed.', 'institution' => 'Loreto House Kolkata', 'year' => 2020],
            ],
        ];

        /** @var array<string, StaffMember> $staffByCode */
        $staffByCode = [];
        foreach ($staffSpecs as $spec) {
            /** @var StaffMember|null $existingStaff */
            $existingStaff = StaffMember::query()->where('staff_code', $spec['staff_code'])->first();
            if ($existingStaff === null) {
                $existingStaff = $staffService->save(
                    attributes: [
                        'primary_campus_id' => $spec['campus'],
                        'user_id' => $spec['user_id'],
                        'staff_department_id' => $deptsByCode[$spec['dept']]->id,
                        'staff_code' => $spec['staff_code'],
                        'full_name' => $spec['full_name'],
                        'designation' => $spec['designation'],
                        'staff_category' => $spec['staff_category'],
                        'joining_on' => '2022-04-01',
                        'status' => 'active',
                        'phone' => $spec['phone'],
                        'email' => $spec['email'],
                        'pan_number' => $spec['pan'],
                        'bank_account_number' => $spec['bank'],
                        'ifsc_code' => $spec['ifsc'],
                        'encrypted_base_salary_paisa' => $spec['base'],
                        'encrypted_allowances_paisa' => $spec['allow'],
                    ],
                    existing: null,
                    actorUserId: (int) $admin->id,
                    actorRole: 'school_admin',
                );
            }
            $staffByCode[$spec['staff_code']] = $existingStaff;

            StaffQualification::query()->firstOrCreate(
                [
                    'staff_member_id' => $existingStaff->id,
                    'degree' => $spec['qual']['degree'],
                ],
                [
                    'institution_name' => $spec['qual']['institution'],
                    'completion_year' => $spec['qual']['year'],
                ],
            );
        }

        // Assign teaching allocations & Class Teachers on Sections (populating deferred class_teacher_staff_id)
        /** @var StaffAllocationService $allocationService */
        $allocationService = app(StaffAllocationService::class);
        $allocationSpecs = [
            ['staff' => 'STF-2026-002', 'campus' => $mainCampus->id, 'unit' => 'CLS-9', 'sec' => 'B', 'subj' => 'ENG', 'class_teacher' => true],
            ['staff' => 'STF-2026-002', 'campus' => $mainCampus->id, 'unit' => 'CLS-10', 'sec' => 'A', 'subj' => 'ENG', 'class_teacher' => true],
            ['staff' => 'STF-2026-003', 'campus' => $juniorCampus->id, 'unit' => 'CLS-4', 'sec' => 'A', 'subj' => 'MATH', 'class_teacher' => true],
            ['staff' => 'STF-2026-006', 'campus' => $mainCampus->id, 'unit' => 'CLS-11', 'sec' => 'A', 'subj' => 'PHY', 'class_teacher' => false],
            ['staff' => 'STF-2026-007', 'campus' => $mainCampus->id, 'unit' => 'CLS-10', 'sec' => 'A', 'subj' => 'MATH', 'class_teacher' => false],
        ];

        foreach ($allocationSpecs as $alloc) {
            /** @var AcademicUnit $unit */
            $unit = AcademicUnit::query()->where('code', $alloc['unit'])->firstOrFail();
            /** @var Section $section */
            $section = Section::query()
                ->where('campus_id', $alloc['campus'])
                ->where('academic_session_id', $session26->id)
                ->where('academic_unit_id', $unit->id)
                ->where('name', $alloc['sec'])
                ->firstOrFail();
            /** @var Subject $subject */
            $subject = Subject::query()->where('code', $alloc['subj'])->firstOrFail();
            $staffMember = $staffByCode[$alloc['staff']];

            $exists = StaffSubjectAllocation::query()
                ->where('academic_session_id', $session26->id)
                ->where('staff_member_id', $staffMember->id)
                ->where('section_id', $section->id)
                ->where('subject_id', $subject->id)
                ->exists();

            if (!$exists) {
                $allocationService->assignSubjectAndOptionalClassTeacher(
                    campusId: $alloc['campus'],
                    academicSessionId: (int) $session26->id,
                    staffMemberId: (int) $staffMember->id,
                    sectionId: (int) $section->id,
                    subjectId: (int) $subject->id,
                    isClassTeacher: $alloc['class_teacher'],
                    actorUserId: (int) $admin->id,
                    actorRole: 'school_admin',
                );
            }
        }

        // Bilingual Certificate Templates
        $templates = [
            [
                'code' => 'TC-STD',
                'name' => 'Standard Bilingual Transfer Certificate (CBSE)',
                'type' => 'tc',
                'html' => '<div class="cert"><div class="header"><h1>{{institution_name}} ({{campus_name}})</h1><h2>स्थानांतरण प्रमाण-पत्र / TRANSFER CERTIFICATE</h2></div><p>Serial: <strong>{{serial_number}}</strong> | Admission No: <strong>{{admission_number}}</strong> | SR No: <strong>{{sr_number}}</strong></p><p>This is to certify that <strong>{{student_name}}</strong> (Ward of {{guardian_name}}), Date of Birth <strong>{{dob}}</strong>, APAAR <strong>{{apaar_id}}</strong>, UDISE PEN <strong>{{udise_pen}}</strong>, last studied in <strong>{{last_class}}</strong> ({{session_code}}).</p><p>Reason for Leaving: {{leaving_reason}} | Date of Leaving: {{effective_leaving_on}}</p><div class="footer">Issued on {{issue_date}} | Token: {{verification_token}}</div></div>',
            ],
            [
                'code' => 'BONAFIDE-STD',
                'name' => 'Standard Bilingual Bonafide Student Certificate',
                'type' => 'bonafide',
                'html' => '<div class="cert"><div class="header"><h1>{{institution_name}} ({{campus_name}})</h1><h2>अध्ययन प्रमाण-पत्र / BONAFIDE CERTIFICATE</h2></div><p>Serial: <strong>{{serial_number}}</strong> | Admission No: <strong>{{admission_number}}</strong></p><p>This certifies that <strong>{{student_name}}</strong> (D.O.B. {{dob}}, S/o or D/o {{guardian_name}}) is a bonafide student studying in <strong>{{last_class}}</strong> during Academic Session <strong>{{session_code}}</strong>.</p><div class="footer">Issued on {{issue_date}} | Verification Token: {{verification_token}}</div></div>',
            ],
            [
                'code' => 'CHARACTER-STD',
                'name' => 'Standard Character & Conduct Certificate',
                'type' => 'character',
                'html' => '<div class="cert"><div class="header"><h1>{{institution_name}} ({{campus_name}})</h1><h2>चरित्र प्रमाण-पत्र / CHARACTER CERTIFICATE</h2></div><p>Serial: <strong>{{serial_number}}</strong> | SR No: <strong>{{sr_number}}</strong></p><p>Certified that <strong>{{student_name}}</strong> (Ward of {{guardian_name}}) of class <strong>{{last_class}}</strong> bears a good moral character during session {{session_code}}.</p><div class="footer">Issued on {{issue_date}}</div></div>',
            ],
        ];

        /** @var array<string, CertificateTemplate> $templatesByCode */
        $templatesByCode = [];
        foreach ($templates as $tpl) {
            /** @var CertificateTemplate $templateModel */
            $templateModel = CertificateTemplate::query()->firstOrCreate(
                ['code' => $tpl['code']],
                [
                    'name' => $tpl['name'],
                    'certificate_type' => $tpl['type'],
                    'html_template' => $tpl['html'],
                    'locale' => 'bi',
                    'is_active' => true,
                ],
            );
            $templatesByCode[$tpl['code']] = $templateModel;
        }

        // 30 Realistic Indian Students across Nursery..Class 12 + 4 multi-child sibling Guardian families
        $pcmGroupId = SubjectGroup::query()->where('stream_code', 'PCM')->value('id');
        $pcbGroupId = SubjectGroup::query()->where('stream_code', 'PCB')->value('id');
        $commGroupId = SubjectGroup::query()->where('stream_code', 'COMMERCE')->value('id');

        $studentSpecs = [
            // Sibling Family 1: Rajesh Sharma (guardian@vidya.erp.test) -> Aarav (CLS-9 MAIN) & Ananya (CLS-4 JUNIOR)
            ['adm' => 'ADM-2026-00001', 'sr' => 'SR-2026-00001', 'name' => 'Aarav Sharma', 'dob' => '2012-07-14', 'gender' => 'male', 'unit' => 'CLS-9', 'sec' => 'B', 'roll' => '09B01', 'user_id' => $seededUsers['student']->id, 'g_name' => 'Rajesh Sharma', 'g_phone' => '9811000008', 'g_email' => 'guardian@vidya.erp.test', 'g_user' => $seededUsers['guardian']->id, 'rel' => 'father', 'apaar' => '120000000001', 'pen' => 'UDPEN20260001', 'cat' => 'general', 'bpl' => false, 'bg' => 'B+', 'prev' => 'CLS-8'],
            ['adm' => 'ADM-2026-00002', 'sr' => 'SR-2026-00002', 'name' => 'Ananya Sharma', 'dob' => '2017-03-22', 'gender' => 'female', 'unit' => 'CLS-4', 'sec' => 'A', 'roll' => '04A01', 'user_id' => null, 'g_name' => 'Rajesh Sharma', 'g_phone' => '9811000008', 'g_email' => 'guardian@vidya.erp.test', 'g_user' => $seededUsers['guardian']->id, 'rel' => 'father', 'apaar' => '120000000002', 'pen' => 'UDPEN20260002', 'cat' => 'general', 'bpl' => false, 'bg' => 'B+', 'prev' => 'CLS-3'],
            // Sibling Family 2: Suresh Patel -> Rohan (CLS-10 MAIN) & Diya (CLS-6 MAIN)
            ['adm' => 'ADM-2026-00003', 'sr' => 'SR-2026-00003', 'name' => 'Rohan Patel', 'dob' => '2011-05-19', 'gender' => 'male', 'unit' => 'CLS-10', 'sec' => 'A', 'roll' => '10A01', 'user_id' => null, 'g_name' => 'Suresh Patel', 'g_phone' => '9822000011', 'g_email' => 'suresh.patel@demo.erp.test', 'g_user' => null, 'rel' => 'father', 'apaar' => '120000000003', 'pen' => 'UDPEN20260003', 'cat' => 'obc', 'bpl' => false, 'bg' => 'O+', 'prev' => 'CLS-9'],
            ['adm' => 'ADM-2026-00004', 'sr' => 'SR-2026-00004', 'name' => 'Diya Patel', 'dob' => '2015-08-03', 'gender' => 'female', 'unit' => 'CLS-6', 'sec' => 'A', 'roll' => '06A01', 'user_id' => null, 'g_name' => 'Suresh Patel', 'g_phone' => '9822000011', 'g_email' => 'suresh.patel@demo.erp.test', 'g_user' => null, 'rel' => 'father', 'apaar' => '120000000004', 'pen' => 'UDPEN20260004', 'cat' => 'obc', 'bpl' => false, 'bg' => 'O+', 'prev' => null],
            // Sibling Family 3: Farzana Khan -> Zoya (CLS-11 PCM MAIN) & Ayaan (CLS-5 JUNIOR)
            ['adm' => 'ADM-2026-00005', 'sr' => 'SR-2026-00005', 'name' => 'Zoya Khan', 'dob' => '2010-01-27', 'gender' => 'female', 'unit' => 'CLS-11', 'sec' => 'A', 'roll' => '11A01', 'group' => $pcmGroupId, 'user_id' => null, 'g_name' => 'Farzana Khan', 'g_phone' => '9833000012', 'g_email' => 'farzana.khan@demo.erp.test', 'g_user' => null, 'rel' => 'mother', 'apaar' => '120000000005', 'pen' => 'UDPEN20260005', 'cat' => 'general', 'bpl' => false, 'bg' => 'A+', 'prev' => 'CLS-10'],
            ['adm' => 'ADM-2026-00006', 'sr' => 'SR-2026-00006', 'name' => 'Ayaan Khan', 'dob' => '2016-11-12', 'gender' => 'male', 'unit' => 'CLS-5', 'sec' => 'B', 'roll' => '05B01', 'user_id' => null, 'g_name' => 'Farzana Khan', 'g_phone' => '9833000012', 'g_email' => 'farzana.khan@demo.erp.test', 'g_user' => null, 'rel' => 'mother', 'apaar' => '120000000006', 'pen' => 'UDPEN20260006', 'cat' => 'general', 'bpl' => false, 'bg' => 'A+', 'prev' => null],
            // Sibling Family 4: Venkatesh Iyer -> Karthik (CLS-12 MAIN) & Shruti (CLS-8 MAIN)
            ['adm' => 'ADM-2026-00007', 'sr' => 'SR-2026-00007', 'name' => 'Karthik Iyer', 'dob' => '2009-04-09', 'gender' => 'male', 'unit' => 'CLS-12', 'sec' => 'A', 'roll' => '12A01', 'user_id' => null, 'g_name' => 'Venkatesh Iyer', 'g_phone' => '9844000013', 'g_email' => 'v.iyer@demo.erp.test', 'g_user' => null, 'rel' => 'father', 'apaar' => '120000000007', 'pen' => 'UDPEN20260007', 'cat' => 'general', 'bpl' => false, 'bg' => 'AB+', 'prev' => 'CLS-11'],
            ['adm' => 'ADM-2026-00008', 'sr' => 'SR-2026-00008', 'name' => 'Shruti Iyer', 'dob' => '2013-09-18', 'gender' => 'female', 'unit' => 'CLS-8', 'sec' => 'A', 'roll' => '08A01', 'user_id' => null, 'g_name' => 'Venkatesh Iyer', 'g_phone' => '9844000013', 'g_email' => 'v.iyer@demo.erp.test', 'g_user' => null, 'rel' => 'father', 'apaar' => '120000000008', 'pen' => 'UDPEN20260008', 'cat' => 'general', 'bpl' => false, 'bg' => 'AB+', 'prev' => null],
            // Additional 22 students spanning NUR..CLS-12 cleanly
            ['adm' => 'ADM-2026-00009', 'sr' => 'SR-2026-00009', 'name' => 'Vihaan Malhotra', 'dob' => '2022-06-11', 'gender' => 'male', 'unit' => 'NUR', 'sec' => 'A', 'roll' => 'NURA01', 'g_name' => 'Nitin Malhotra', 'g_phone' => '9855000009', 'apaar' => '120000000009', 'pen' => 'UDPEN20260009'],
            ['adm' => 'ADM-2026-00010', 'sr' => 'SR-2026-00010', 'name' => 'Myra Kapoor', 'dob' => '2022-08-05', 'gender' => 'female', 'unit' => 'NUR', 'sec' => 'B', 'roll' => 'NURB01', 'g_name' => 'Ritu Kapoor', 'g_phone' => '9855000010', 'apaar' => '120000000010', 'pen' => 'UDPEN20260010'],
            ['adm' => 'ADM-2026-00011', 'sr' => 'SR-2026-00011', 'name' => 'Reyansh Mehta', 'dob' => '2021-05-15', 'gender' => 'male', 'unit' => 'LKG', 'sec' => 'A', 'roll' => 'LKGA01', 'g_name' => 'Harish Mehta', 'g_phone' => '9855000011', 'apaar' => '120000000011', 'pen' => 'UDPEN20260011'],
            ['adm' => 'ADM-2026-00012', 'sr' => 'SR-2026-00012', 'name' => 'Kiara Nair', 'dob' => '2020-07-23', 'gender' => 'female', 'unit' => 'UKG', 'sec' => 'A', 'roll' => 'UKGA01', 'g_name' => 'Deepak Nair', 'g_phone' => '9855000012', 'apaar' => '120000000012', 'pen' => 'UDPEN20260012'],
            ['adm' => 'ADM-2026-00013', 'sr' => 'SR-2026-00013', 'name' => 'Advait Kulkarni', 'dob' => '2019-09-10', 'gender' => 'male', 'unit' => 'CLS-1', 'sec' => 'A', 'roll' => '01A01', 'g_name' => 'Prashant Kulkarni', 'g_phone' => '9855000013', 'apaar' => '120000000013', 'pen' => 'UDPEN20260013'],
            ['adm' => 'ADM-2026-00014', 'sr' => 'SR-2026-00014', 'name' => 'Ira Banerjee', 'dob' => '2019-11-29', 'gender' => 'female', 'unit' => 'CLS-1', 'sec' => 'B', 'roll' => '01B01', 'g_name' => 'Subhash Banerjee', 'g_phone' => '9855000014', 'apaar' => '120000000014', 'pen' => 'UDPEN20260014'],
            ['adm' => 'ADM-2026-00015', 'sr' => 'SR-2026-00015', 'name' => 'Kabir Joshi', 'dob' => '2018-10-02', 'gender' => 'male', 'unit' => 'CLS-2', 'sec' => 'A', 'roll' => '02A01', 'g_name' => 'Manoj Joshi', 'g_phone' => '9855000015', 'apaar' => '120000000015', 'pen' => 'UDPEN20260015'],
            ['adm' => 'ADM-2026-00016', 'sr' => 'SR-2026-00016', 'name' => 'Saanvi Gupta', 'dob' => '2017-12-19', 'gender' => 'female', 'unit' => 'CLS-3', 'sec' => 'A', 'roll' => '03A01', 'g_name' => 'Alok Gupta', 'g_phone' => '9855000016', 'apaar' => '120000000016', 'pen' => 'UDPEN20260016'],
            ['adm' => 'ADM-2026-00017', 'sr' => 'SR-2026-00017', 'name' => 'Arjun Choudhary', 'dob' => '2017-01-30', 'gender' => 'male', 'unit' => 'CLS-4', 'sec' => 'B', 'roll' => '04B01', 'g_name' => 'Rajendra Choudhary', 'g_phone' => '9855000017', 'apaar' => '120000000017', 'pen' => 'UDPEN20260017', 'cat' => 'obc'],
            ['adm' => 'ADM-2026-00018', 'sr' => 'SR-2026-00018', 'name' => 'Pari Yadav', 'dob' => '2016-02-14', 'gender' => 'female', 'unit' => 'CLS-5', 'sec' => 'A', 'roll' => '05A01', 'g_name' => 'Dinesh Yadav', 'g_phone' => '9855000018', 'apaar' => '120000000018', 'pen' => 'UDPEN20260018', 'cat' => 'ews', 'bpl' => true],
            ['adm' => 'ADM-2026-00019', 'sr' => 'SR-2026-00019', 'name' => 'Devansh Verma', 'dob' => '2015-03-07', 'gender' => 'male', 'unit' => 'CLS-6', 'sec' => 'B', 'roll' => '06B01', 'g_name' => 'Rakesh Verma', 'g_phone' => '9855000019', 'apaar' => '120000000019', 'pen' => 'UDPEN20260019'],
            ['adm' => 'ADM-2026-00020', 'sr' => 'SR-2026-00020', 'name' => 'Tanya Bansal', 'dob' => '2014-04-21', 'gender' => 'female', 'unit' => 'CLS-7', 'sec' => 'A', 'roll' => '07A01', 'g_name' => 'Pankaj Bansal', 'g_phone' => '9855000020', 'apaar' => '120000000020', 'pen' => 'UDPEN20260020'],
            ['adm' => 'ADM-2026-00021', 'sr' => 'SR-2026-00021', 'name' => 'Yashwant Singh', 'dob' => '2014-06-15', 'gender' => 'male', 'unit' => 'CLS-7', 'sec' => 'B', 'roll' => '07B01', 'g_name' => 'Mahendra Singh', 'g_phone' => '9855000021', 'apaar' => '120000000021', 'pen' => 'UDPEN20260021'],
            ['adm' => 'ADM-2026-00022', 'sr' => 'SR-2026-00022', 'name' => 'Niharika Das', 'dob' => '2013-07-08', 'gender' => 'female', 'unit' => 'CLS-8', 'sec' => 'B', 'roll' => '08B01', 'g_name' => 'Tapan Das', 'g_phone' => '9855000022', 'apaar' => '120000000022', 'pen' => 'UDPEN20260022', 'cat' => 'sc'],
            ['adm' => 'ADM-2026-00023', 'sr' => 'SR-2026-00023', 'name' => 'Pranav Mishra', 'dob' => '2012-08-19', 'gender' => 'male', 'unit' => 'CLS-9', 'sec' => 'A', 'roll' => '09A01', 'g_name' => 'Ashish Mishra', 'g_phone' => '9855000023', 'apaar' => '120000000023', 'pen' => 'UDPEN20260023'],
            ['adm' => 'ADM-2026-00024', 'sr' => 'SR-2026-00024', 'name' => 'Meenakshi Pillai', 'dob' => '2012-09-25', 'gender' => 'female', 'unit' => 'CLS-9', 'sec' => 'B', 'roll' => '09B02', 'g_name' => 'Narayan Pillai', 'g_phone' => '9855000024', 'apaar' => '120000000024', 'pen' => 'UDPEN20260024'],
            ['adm' => 'ADM-2026-00025', 'sr' => 'SR-2026-00025', 'name' => 'Siddharth Jain', 'dob' => '2011-10-12', 'gender' => 'male', 'unit' => 'CLS-10', 'sec' => 'A', 'roll' => '10A02', 'g_name' => 'Vivek Jain', 'g_phone' => '9855000025', 'apaar' => '120000000025', 'pen' => 'UDPEN20260025'],
            ['adm' => 'ADM-2026-00026', 'sr' => 'SR-2026-00026', 'name' => 'Aishwarya Reddy', 'dob' => '2011-11-04', 'gender' => 'female', 'unit' => 'CLS-10', 'sec' => 'B', 'roll' => '10B01', 'g_name' => 'Srinivas Reddy', 'g_phone' => '9855000026', 'apaar' => '120000000026', 'pen' => 'UDPEN20260026'],
            ['adm' => 'ADM-2026-00027', 'sr' => 'SR-2026-00027', 'name' => 'Ishaan Saxena', 'dob' => '2010-03-17', 'gender' => 'male', 'unit' => 'CLS-11', 'sec' => 'A', 'roll' => '11A02', 'group' => $pcbGroupId, 'g_name' => 'Anurag Saxena', 'g_phone' => '9855000027', 'apaar' => '120000000027', 'pen' => 'UDPEN20260027'],
            ['adm' => 'ADM-2026-00028', 'sr' => 'SR-2026-00028', 'name' => 'Riya Chatterjee', 'dob' => '2010-05-29', 'gender' => 'female', 'unit' => 'CLS-11', 'sec' => 'B', 'roll' => '11B01', 'group' => $commGroupId, 'g_name' => 'Sourav Chatterjee', 'g_phone' => '9855000028', 'apaar' => '120000000028', 'pen' => 'UDPEN20260028'],
            ['adm' => 'ADM-2026-00029', 'sr' => 'SR-2026-00029', 'name' => 'Harshvardhan Tiwary', 'dob' => '2009-07-01', 'gender' => 'male', 'unit' => 'CLS-12', 'sec' => 'B', 'roll' => '12B01', 'g_name' => 'Ramesh Tiwary', 'g_phone' => '9855000029', 'apaar' => '120000000029', 'pen' => 'UDPEN20260029', 'cat' => 'st'],
            ['adm' => 'ADM-2026-00030', 'sr' => 'SR-2026-00030', 'name' => 'Nandini Chauhan', 'dob' => '2009-09-14', 'gender' => 'female', 'unit' => 'CLS-12', 'sec' => 'B', 'roll' => '12B02', 'g_name' => 'Bhupendra Chauhan', 'g_phone' => '9855000030', 'apaar' => '120000000030', 'pen' => 'UDPEN20260030'],
        ];

        /** @var AdmitStudentAction $admitAction */
        $admitAction = app(AdmitStudentAction::class);

        foreach ($studentSpecs as $spec) {
            /** @var AcademicUnit $unit */
            $unit = AcademicUnit::query()->where('code', $spec['unit'])->firstOrFail();
            $targetCampusId = in_array($spec['unit'], ['NUR', 'LKG', 'UKG', 'CLS-1', 'CLS-2', 'CLS-3', 'CLS-4', 'CLS-5'], true)
                ? $juniorCampus->id
                : $mainCampus->id;

            /** @var Section $section */
            $section = Section::query()
                ->where('campus_id', $targetCampusId)
                ->where('academic_session_id', $session26->id)
                ->where('academic_unit_id', $unit->id)
                ->where('name', $spec['sec'])
                ->firstOrFail();

            /** @var Student|null $student */
            $student = Student::query()->where('admission_number', $spec['adm'])->first();

            if ($student === null) {
                $student = $admitAction->execute(
                    data: [
                        'campus_id' => $targetCampusId,
                        'academic_session_id' => (int) $session26->id,
                        'academic_unit_id' => (int) $unit->id,
                        'section_id' => (int) $section->id,
                        'user_id' => $spec['user_id'] ?? null,
                        'admission_number' => $spec['adm'],
                        'sr_number' => $spec['sr'],
                        'full_name' => $spec['name'],
                        'date_of_birth' => $spec['dob'],
                        'gender' => $spec['gender'],
                        'roll_number' => $spec['roll'],
                        'effective_join_on' => '2026-04-01',
                        'apaar_id' => $spec['apaar'],
                        'apaar_verified' => true,
                        'udise_pen' => $spec['pen'],
                        'udise_pen_verified' => true,
                        'social_category' => $spec['cat'] ?? 'general',
                        'bpl_status' => $spec['bpl'] ?? false,
                        'blood_group' => $spec['bg'] ?? 'O+',
                        'guardian_user_id' => $spec['g_user'] ?? null,
                        'guardian_name' => $spec['g_name'],
                        'guardian_phone' => $spec['g_phone'],
                        'guardian_email' => $spec['g_email'] ?? null,
                        'relationship' => $spec['rel'] ?? 'father',
                        'subject_group_id' => $spec['group'] ?? null,
                    ],
                    actorUserId: (int) $admin->id,
                    actorRole: 'school_admin',
                );
            }

            if (!empty($spec['prev'])) {
                /** @var AcademicUnit $prevUnit */
                $prevUnit = AcademicUnit::query()->where('code', $spec['prev'])->firstOrFail();
                /** @var Section $prevSection */
                $prevSection = Section::query()
                    ->where('academic_session_id', $session26->id)
                    ->where('academic_unit_id', $prevUnit->id)
                    ->firstOrFail();

                StudentEnrollment::query()->firstOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_session_id' => $session25->id,
                    ],
                    [
                        'campus_id' => $prevSection->campus_id,
                        'academic_unit_id' => $prevUnit->id,
                        'section_id' => $prevSection->id,
                        'roll_number' => 'HIST-'.$spec['roll'],
                        'enrollment_status' => 'promoted',
                        'enrolled_on' => '2025-04-01',
                        'closed_on' => '2026-03-31',
                    ],
                );
            }
        }

        // Seed explicit DPDP communication consents for Rajesh Sharma's linked children
        /** @var Guardian $sharmaGuardian */
        $sharmaGuardian = Guardian::query()->where('primary_phone', '9811000008')->firstOrFail();
        /** @var Student $aarav */
        $aarav = Student::query()->where('admission_number', 'ADM-2026-00001')->firstOrFail();
        /** @var ConsentService $consentService */
        $consentService = app(ConsentService::class);

        foreach (['push', 'whatsapp', 'dlt_sms'] as $channel) {
            $hasConsent = ParentalConsent::query()
                ->where('guardian_id', $sharmaGuardian->id)
                ->where('student_id', $aarav->id)
                ->where('consent_category', 'institutional_notices')
                ->where('channel', $channel)
                ->exists();

            if (!$hasConsent) {
                $consentService->recordConsent(
                    guardianId: (int) $sharmaGuardian->id,
                    studentId: (int) $aarav->id,
                    consentCategory: 'institutional_notices',
                    channel: $channel,
                    isGranted: true,
                    purposeText: 'Attendance alerts, fee reminders, and circular updates.',
                    policyVersion: '2026.1',
                    verificationMethod: 'admission_form',
                    actorUserId: (int) $seededUsers['guardian']->id,
                    actorRole: 'guardian',
                    campusId: $mainCampus->id,
                );
            }
        }

        // Seed 1 sample Admission Enquiry + 1 verified Admission Application ready for UI admission
        /** @var AcademicUnit $cls6 */
        $cls6 = AcademicUnit::query()->where('code', 'CLS-6')->firstOrFail();
        /** @var AcademicUnit $cls1 */
        $cls1 = AcademicUnit::query()->where('code', 'CLS-1')->firstOrFail();

        AdmissionEnquiry::query()->firstOrCreate(
            [
                'campus_id' => $juniorCampus->id,
                'academic_session_id' => $session26->id,
                'student_name' => 'Karanveer Kapoor',
                'guardian_phone' => '9899112233',
            ],
            [
                'target_academic_unit_id' => $cls1->id,
                'guardian_name' => 'Rohan Kapoor',
                'guardian_email' => 'rohan.kapoor@demo.erp.test',
                'status' => 'follow_up',
                'notes' => 'Scheduled campus tour at Junior Wing.',
            ],
        );

        AdmissionApplication::query()->firstOrCreate(
            ['application_number' => 'APP-2026-90001'],
            [
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session26->id,
                'academic_unit_id' => $cls6->id,
                'student_name' => 'Meera Deshpande',
                'date_of_birth' => '2015-05-11',
                'gender' => 'female',
                'guardian_name' => 'Amol Deshpande',
                'guardian_phone' => '9899445566',
                'guardian_email' => 'amol.deshpande@demo.erp.test',
                'relationship' => 'father',
                'status' => 'verified',
                'submitted_at' => now()->subDays(2),
                'verified_by_user_id' => $principal->id,
                'verified_at' => now()->subDay(),
                'remarks' => 'Birth certificate & previous marksheet verified.',
            ],
        );

        // Seed 1 sample issued Bonafide certificate cleanly (idempotent)
        $bonafideTpl = $templatesByCode['BONAFIDE-STD'];
        $certExists = CertificateIssue::query()
            ->where('student_id', $aarav->id)
            ->where('certificate_template_id', $bonafideTpl->id)
            ->exists();

        if (!$certExists) {
            /** @var StudentEnrollment $aaravEnrollment */
            $aaravEnrollment = StudentEnrollment::query()
                ->where('student_id', $aarav->id)
                ->where('academic_session_id', $session26->id)
                ->firstOrFail();

            $originalPdfDriver = config('erp.pdf_driver');
            if ($originalPdfDriver !== 'fake' && empty(config('erp.browsershot.chrome_path'))) {
                app()->instance(PdfRendererInterface::class, new FakePdfRenderer);
            }

            if (
                config('filesystems.disks.tenant_s3.driver') === 's3'
                && (
                    !class_exists(PortableVisibilityConverter::class)
                    || empty(config('filesystems.disks.tenant_s3.bucket'))
                )
            ) {
                if (app()->runningUnitTests()) {
                    Storage::fake('tenant_s3');
                } else {
                    Storage::set('tenant_s3', Storage::build([
                        'driver' => 'local',
                        'root' => storage_path('app/private/'.ltrim((string) config('filesystems.disks.tenant_s3.root'), '/')),
                        'visibility' => 'private',
                        'throw' => true,
                    ]));
                }
            }

            try {
                /** @var IssueCertificateAction $issueCertAction */
                $issueCertAction = app(IssueCertificateAction::class);
                $issueCertAction->execute(
                    student: $aarav,
                    enrollment: $aaravEnrollment,
                    template: $bonafideTpl,
                    actorUserId: (int) $admin->id,
                    actorRole: 'school_admin',
                );
            } finally {
                if ($originalPdfDriver !== 'fake' && empty(config('erp.browsershot.chrome_path'))) {
                    app()->forgetInstance(PdfRendererInterface::class);
                }
            }
        }
    }

    /**
     * @param  array<string, User>  $seededUsers
     */
    private function seedStage8TimetableAndAttendance(Campus $mainCampus, Campus $juniorCampus, array $seededUsers): void
    {
        $principal = $seededUsers['principal'];
        $coordinator = $seededUsers['academic_coordinator'];
        $classTeacher = $seededUsers['class_teacher'];
        $juniorTeacher = $seededUsers['subject_teacher'];

        /** @var TenantSettingService $settingService */
        $settingService = app(TenantSettingService::class);
        $bellSchedulePayload = [
            'shift_start' => '08:00',
            'shift_end' => '14:00',
            'periods' => [
                ['period_number' => 1, 'label' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:40'],
                ['period_number' => 2, 'label' => 'Period 2', 'starts_at' => '08:40', 'ends_at' => '09:20'],
                ['period_number' => 3, 'label' => 'Period 3', 'starts_at' => '09:20', 'ends_at' => '10:00'],
                ['period_number' => 4, 'label' => 'Period 4', 'starts_at' => '10:00', 'ends_at' => '10:40'],
                ['period_number' => 5, 'label' => 'Period 5', 'starts_at' => '11:00', 'ends_at' => '11:40'],
                ['period_number' => 6, 'label' => 'Period 6', 'starts_at' => '11:40', 'ends_at' => '12:20'],
                ['period_number' => 7, 'label' => 'Period 7', 'starts_at' => '12:20', 'ends_at' => '13:00'],
                ['period_number' => 8, 'label' => 'Period 8', 'starts_at' => '13:00', 'ends_at' => '13:40'],
            ],
        ];
        $substitutionRulesPayload = [
            'max_daily_substitutions' => 2,
            'max_weekly_substitutions' => 6,
            'morning_leave_cutoff' => '07:30',
            'weight_same_subject' => 40,
            'weight_same_unit' => 20,
            'weight_low_daily_load' => 25,
            'weight_low_weekly_load' => 15,
        ];

        foreach ([$mainCampus->id, $juniorCampus->id] as $cid) {
            $settingService->putGroup(
                campusId: $cid,
                group: TenantSettingService::GROUP_TIMETABLE,
                key: TenantSettingService::KEY_BELL_SCHEDULE,
                value: $bellSchedulePayload,
            );
            $settingService->putGroup(
                campusId: $cid,
                group: TenantSettingService::GROUP_SUBSTITUTION,
                key: TenantSettingService::KEY_RULES,
                value: $substitutionRulesPayload,
            );
        }

        /** @var AcademicSession $session26 */
        $session26 = AcademicSession::query()->where('session_code', '2026-27')->firstOrFail();

        $sectionFinder = static function (int $campusId, string $unitCode, string $sectionName) use ($session26): Section {
            /** @var AcademicUnit $unit */
            $unit = AcademicUnit::query()->where('code', $unitCode)->firstOrFail();

            /** @var Section */
            return Section::query()
                ->where('campus_id', $campusId)
                ->where('academic_session_id', $session26->id)
                ->where('academic_unit_id', $unit->id)
                ->where('name', $sectionName)
                ->firstOrFail();
        };

        $sec9B = $sectionFinder($mainCampus->id, 'CLS-9', 'B');
        $sec10A = $sectionFinder($mainCampus->id, 'CLS-10', 'A');
        $sec11A = $sectionFinder($mainCampus->id, 'CLS-11', 'A');
        $sec4A = $sectionFinder($juniorCampus->id, 'CLS-4', 'A');

        /** @var array<string, Subject> $subjects */
        $subjects = Subject::query()->whereIn('code', ['ENG', 'HIN', 'MATH', 'SCI', 'SST', 'PHY'])->get()->keyBy('code')->all();
        /** @var array<string, StaffMember> $staff */
        $staff = StaffMember::query()->whereIn('staff_code', [
            'STF-2026-002',
            'STF-2026-003',
            'STF-2026-004',
            'STF-2026-006',
            'STF-2026-007',
            'STF-2026-008',
        ])->get()->keyBy('staff_code')->all();

        // Clash-free Mon-Fri Periods 1..3 (zero section, room, or teacher time overlaps;
        // Dr. Kavita Kulkarni STF-2026-006 is free during Period 1 to cover Suresh Verma STF-2026-007).
        $periodTemplates = [
            ['campus_id' => $mainCampus->id, 'section' => $sec9B, 'period' => 1, 'subj' => 'ENG', 'staff' => 'STF-2026-002', 'room' => 'M-201'],
            ['campus_id' => $mainCampus->id, 'section' => $sec10A, 'period' => 1, 'subj' => 'MATH', 'staff' => 'STF-2026-007', 'room' => 'M-301'],
            ['campus_id' => $mainCampus->id, 'section' => $sec11A, 'period' => 1, 'subj' => 'ENG', 'staff' => 'STF-2026-004', 'room' => 'M-401'],
            ['campus_id' => $juniorCampus->id, 'section' => $sec4A, 'period' => 1, 'subj' => 'MATH', 'staff' => 'STF-2026-003', 'room' => 'J-104'],

            ['campus_id' => $mainCampus->id, 'section' => $sec9B, 'period' => 2, 'subj' => 'MATH', 'staff' => 'STF-2026-007', 'room' => 'M-201'],
            ['campus_id' => $mainCampus->id, 'section' => $sec10A, 'period' => 2, 'subj' => 'ENG', 'staff' => 'STF-2026-002', 'room' => 'M-301'],
            ['campus_id' => $mainCampus->id, 'section' => $sec11A, 'period' => 2, 'subj' => 'PHY', 'staff' => 'STF-2026-006', 'room' => 'LAB-PHY'],
            ['campus_id' => $juniorCampus->id, 'section' => $sec4A, 'period' => 2, 'subj' => 'ENG', 'staff' => 'STF-2026-008', 'room' => 'J-104'],

            ['campus_id' => $mainCampus->id, 'section' => $sec9B, 'period' => 3, 'subj' => 'SCI', 'staff' => 'STF-2026-006', 'room' => 'M-201'],
            ['campus_id' => $mainCampus->id, 'section' => $sec10A, 'period' => 3, 'subj' => 'SST', 'staff' => 'STF-2026-004', 'room' => 'M-301'],
            ['campus_id' => $juniorCampus->id, 'section' => $sec4A, 'period' => 3, 'subj' => 'HIN', 'staff' => 'STF-2026-008', 'room' => 'J-104'],
        ];

        /** @var TimetableService $timetableService */
        $timetableService = app(TimetableService::class);
        $monCls10MathSlot = null;

        for ($day = 1; $day <= 5; $day++) {
            foreach ($periodTemplates as $tpl) {
                /** @var TimetableSlot|null $existingSlot */
                $existingSlot = TimetableSlot::query()
                    ->where('academic_session_id', $session26->id)
                    ->where('section_id', $tpl['section']->id)
                    ->where('day_of_week', $day)
                    ->where('period_number', $tpl['period'])
                    ->first();

                $slot = $existingSlot ?? $timetableService->saveSlot(
                    attributes: [
                        'campus_id' => $tpl['campus_id'],
                        'academic_session_id' => (int) $session26->id,
                        'section_id' => (int) $tpl['section']->id,
                        'subject_id' => (int) $subjects[$tpl['subj']]->id,
                        'staff_member_id' => (int) $staff[$tpl['staff']]->id,
                        'day_of_week' => $day,
                        'period_number' => $tpl['period'],
                        'room_code' => $tpl['room'],
                    ],
                    existing: null,
                    actorUserId: (int) $coordinator->id,
                    actorRole: 'academic_coordinator',
                );

                if ($day === 1 && $tpl['section']->id === $sec10A->id && $tpl['period'] === 1) {
                    $monCls10MathSlot = $slot;
                }
            }
        }

        // Deterministic Monday school date inside 2026-27 (2026-08-10 = ISO Day 1)
        $demoDate = '2026-08-10';
        $suresh = $staff['STF-2026-007'];
        $kavita = $staff['STF-2026-006'];
        $priya = $staff['STF-2026-002'];
        $vikram = $staff['STF-2026-003'];

        $leaveExists = StaffLeaveRequest::query()
            ->where('staff_member_id', $suresh->id)
            ->whereDate('starts_on', $demoDate)
            ->whereDate('ends_on', $demoDate)
            ->exists();

        if (!$leaveExists) {
            /** @var SubmitStaffLeaveAction $submitLeaveAction */
            $submitLeaveAction = app(SubmitStaffLeaveAction::class);
            $leaveRequest = $submitLeaveAction->execute(
                staffMemberId: (int) $suresh->id,
                leaveType: 'sick',
                startsOn: $demoDate,
                endsOn: $demoDate,
                reason: 'Scheduled medical checkup',
                requestedByUserId: (int) $coordinator->id,
                actorRole: 'academic_coordinator',
            );

            /** @var DecideStaffLeaveAction $decideLeaveAction */
            $decideLeaveAction = app(DecideStaffLeaveAction::class);
            $decideLeaveAction->approve(
                leaveRequest: $leaveRequest,
                approverUserId: (int) $principal->id,
                actorRole: 'principal',
                notes: 'Approved; Dr. Kavita Kulkarni assigned Period 1 cover.',
            );
        }

        /** @var MarkAttendanceAction $markAction */
        $markAction = app(MarkAttendanceAction::class);
        foreach ([
            [$mainCampus->id, $priya->id, 'present'],
            [$mainCampus->id, $kavita->id, 'present'],
            [$juniorCampus->id, $vikram->id, 'present'],
        ] as [$staffCampusId, $staffId, $staffStatus]) {
            $staffAttExists = StaffAttendanceRecord::query()
                ->where('staff_member_id', $staffId)
                ->whereDate('attendance_date', $demoDate)
                ->exists();

            if (!$staffAttExists) {
                $markAction->markStaffAttendance(
                    campusId: $staffCampusId,
                    staffMemberId: (int) $staffId,
                    attendanceDate: $demoDate,
                    status: $staffStatus,
                    remarks: 'Demo register mark',
                    actorUserId: (int) $principal->id,
                    actorRole: 'principal',
                );
            }
        }

        if ($monCls10MathSlot !== null) {
            $subExists = SubstitutionAssignment::query()
                ->where('timetable_slot_id', $monCls10MathSlot->id)
                ->whereDate('substitution_date', $demoDate)
                ->whereIn('status', ['assigned', 'completed'])
                ->exists();

            if (!$subExists) {
                /** @var AssignSubstituteAction $assignSubAction */
                $assignSubAction = app(AssignSubstituteAction::class);
                $assignSubAction->execute(
                    slot: $monCls10MathSlot,
                    substitutionDate: $demoDate,
                    substituteStaffId: (int) $kavita->id,
                    actorUserId: (int) $coordinator->id,
                    actorRole: 'academic_coordinator',
                );
            }
        }

        // Seed 2 realistic Daily AttendanceSessions on 2026-08-10:
        // 1) CLS-9 B (MAIN) — Finalized (Server-Wins demo ready)
        // 2) CLS-4 A (JUNIOR) — Active (Unfinalized demo ready)
        $cls9SessionExists = AttendanceSession::query()
            ->where('section_id', $sec9B->id)
            ->whereDate('attendance_date', $demoDate)
            ->where('attendance_mode', 'daily')
            ->exists();

        if (!$cls9SessionExists) {
            $cls9Enrollments = StudentEnrollment::query()
                ->where('section_id', $sec9B->id)
                ->where('academic_session_id', $session26->id)
                ->where('enrollment_status', 'active')
                ->orderBy('roll_number')
                ->get();

            $records9 = [];
            foreach ($cls9Enrollments as $idx => $enr) {
                $records9[] = [
                    'student_enrollment_id' => (int) $enr->id,
                    'status' => $idx === 0 ? 'present' : 'absent',
                    'remarks' => $idx === 0 ? null : 'Parent informed leave',
                ];
            }

            if ($records9 !== []) {
                $markAction->markStudentRegister(
                    campusId: $mainCampus->id,
                    sectionId: (int) $sec9B->id,
                    attendanceDate: $demoDate,
                    attendanceMode: 'daily',
                    timetableSlotId: null,
                    records: $records9,
                    actorUserId: (int) $classTeacher->id,
                    actorRole: 'class_teacher',
                    finalizeImmediately: true,
                );
            }
        }

        $cls4SessionExists = AttendanceSession::query()
            ->where('section_id', $sec4A->id)
            ->whereDate('attendance_date', $demoDate)
            ->where('attendance_mode', 'daily')
            ->exists();

        if (!$cls4SessionExists) {
            $cls4Enrollments = StudentEnrollment::query()
                ->where('section_id', $sec4A->id)
                ->where('academic_session_id', $session26->id)
                ->where('enrollment_status', 'active')
                ->orderBy('roll_number')
                ->get();

            $records4 = [];
            foreach ($cls4Enrollments as $enr) {
                $records4[] = [
                    'student_enrollment_id' => (int) $enr->id,
                    'status' => 'present',
                ];
            }

            if ($records4 !== []) {
                $markAction->markStudentRegister(
                    campusId: $juniorCampus->id,
                    sectionId: (int) $sec4A->id,
                    attendanceDate: $demoDate,
                    attendanceMode: 'daily',
                    timetableSlotId: null,
                    records: $records4,
                    actorUserId: (int) $juniorTeacher->id,
                    actorRole: 'subject_teacher',
                    finalizeImmediately: false,
                );
            }
        }
    }
}
