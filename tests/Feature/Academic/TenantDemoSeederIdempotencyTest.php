<?php

declare(strict_types=1);

use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\GradingScale;
use App\Modules\Academic\Models\Tenant\GradingScaleBand;
use App\Modules\Academic\Models\Tenant\PromotionRule;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\Academic\Models\Tenant\SubjectGroup;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\TenantSetting;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use Database\Seeders\TenantDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Stage 6 TenantDemoSeeder Idempotency & Realistic Indian Data Tests.
 *
 * Run: php artisan test --filter=TenantDemoSeederIdempotencyTest
 */
function demoSeederCleanupTestingState(): void
{
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    $tenantIds = DB::connection('central')->table('tenants')->where('slug', 'vidya-bharati')->pluck('id')->all();
    if ($tenantIds !== []) {
        DB::connection('central')->table('tenant_feature_flags')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('tenant_migration_runs')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('domains')->whereIn('tenant_id', $tenantIds)->delete();
        DB::connection('central')->table('tenants')->whereIn('id', $tenantIds)->delete();
    }

    DB::connection('central')->table('organisations')->where('code', 'VIDYA')->delete();
    DB::connection('central')->table('subscription_plans')->where('code', 'PILOT-2000')->delete();
    DB::connection('central')->table('platform_users')->where('email', 'superadmin@erp.test')->delete();

    $host = (string) config('database.connections.central.host', '127.0.0.1');
    $port = (string) config('database.connections.central.port', '3306');
    $user = (string) config('database.connections.central.username', 'erp_local');
    $pass = (string) config('database.connections.central.password', '');
    $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('DROP DATABASE IF EXISTS `erp_testing_vidya_bharati`');
}

describe('TenantDemoSeeder Stage 6 Idempotency', function () {

    it('seeds Vidya Bharati Stage 6 CBSE academic structure and remains 100% idempotent on repeat runs', function () {
        demoSeederCleanupTestingState();

        $seeder = new TenantDemoSeeder;

        try {
            Storage::fake('tenant_s3');

            $seeder->run();
            $seeder->run();

            /** @var Tenant $tenant */
            $tenant = Tenant::on('central')->where('slug', 'vidya-bharati')->firstOrFail();
            tenancy()->initialize($tenant);

            expect(Board::query()->count())->toBe(2);
            expect(AcademicSession::query()->count())->toBe(2);
            expect(AcademicSession::query()->where('is_current', true)->value('session_code'))->toBe('2026-27');
            expect(Term::query()->count())->toBe(2);
            expect(AcademicUnit::query()->count())->toBe(15); // Nursery..Class 12
            expect(Section::query()->count())->toBe(30); // 15 units * 2 sections across JUNIOR & MAIN
            expect(Subject::query()->count())->toBe(13);
            expect(SubjectGroup::query()->count())->toBe(4);
            expect(GradingScale::query()->count())->toBe(1);
            expect(GradingScaleBand::query()->count())->toBe(9);
            expect(PromotionRule::query()->count())->toBe(15);
            expect(AcademicCalendarEvent::query()->count())->toBe(7);
            expect(AcademicPeriodLock::query()->count())->toBe(1);

            // Stage 7 assertions (idempotent across double run)
            expect(StaffDepartment::query()->count())->toBe(4);
            expect(StaffMember::query()->count())->toBe(8);
            expect(Section::query()->whereNotNull('class_teacher_staff_id')->count())->toBe(3);
            expect(CertificateTemplate::query()->count())->toBe(3);
            expect(Student::query()->count())->toBe(30);
            expect(StudentEnrollment::query()->count())->toBe(35); // 30 active (2026-27) + 5 promoted history (2025-26)
            expect(Guardian::query()->count())->toBe(26); // 4 sibling families + 22 distinct
            expect(Guardian::query()->where('primary_phone', '9811000008')->firstOrFail()->students()->count())->toBe(2);
            expect(AdmissionEnquiry::query()->count())->toBe(1);
            expect(AdmissionApplication::query()->count())->toBe(1);
            expect(CertificateIssue::query()->count())->toBe(1);

            // Stage 8 assertions (idempotent across double run)
            expect(TenantSetting::query()->count())->toBe(4); // 2 campuses * (bell_schedule + substitution rules)
            expect(TimetableSlot::query()->count())->toBe(55); // 5 days * 11 slots
            expect(StaffLeaveRequest::query()->where('status', 'approved')->count())->toBe(1);
            expect(StaffAttendanceRecord::query()->count())->toBe(4);
            expect(SubstitutionAssignment::query()->where('status', 'assigned')->count())->toBe(1);
            expect(AttendanceSession::query()->count())->toBe(2);
            expect(AttendanceSession::query()->where('is_finalized', true)->count())->toBe(1);

            tenancy()->end();
        } finally {
            demoSeederCleanupTestingState();
        }
    });
});
