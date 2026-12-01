<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\AcademicCalendarEventResource;
use App\Filament\Admin\Resources\AcademicPeriodLockResource;
use App\Filament\Admin\Resources\SectionResource;
use App\Modules\Academic\Actions\LockAcademicPeriodAction;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Board;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Actions\CreateTenantWithDatabaseAction;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use App\Support\Tenancy\ActiveCampusContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Stage 6 Campus Switcher Scoping, RBAC Policies & Calendar API Tests.
 *
 * Run: php artisan test --filter=AcademicCampusScopingPolicyAndApiTest
 */
describe('Academic Campus Scoping, RBAC Policies & API', function () {

    it('enforces ActiveCampusContext form/query scoping, RBAC policies, and GET /api/v1/calendar/events permissions', function () {
        $tenantIds = [];
        $dbs = [];

        try {
            $suffix = strtolower(Str::random(6));
            $domain = "accamp-{$suffix}.erp.test";
            $dbName = 'erp_accamp_'.$suffix;
            /** @var CreateTenantWithDatabaseAction $provisioner */
            $provisioner = app(CreateTenantWithDatabaseAction::class);
            $tenant = $provisioner->execute([
                'name' => 'Campus Scope School '.$suffix,
                'slug' => 'accamp-'.$suffix,
                'domain' => $domain,
                'tenancy_db_name' => $dbName,
                'is_demo_sandbox' => true,
            ]);
            $tenantIds[] = $tenant->id;
            $dbs[] = $dbName;

            tenancy()->initialize($tenant);

            $institution = Institution::query()->firstOrFail();
            $mainCampus = Campus::query()->where('code', 'MAIN')->firstOrFail();
            $juniorCampus = Campus::query()->create([
                'institution_id' => $institution->id,
                'code' => 'JUNIOR',
                'name' => 'Junior Wing',
                'is_primary' => false,
                'is_active' => true,
            ]);

            $schoolAdmin = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'School Admin',
                'email' => 'admin@camp.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $schoolAdmin->assignRole('school_admin');

            $accountant = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Accountant',
                'email' => 'acc@camp.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $accountant->assignRole('accountant');

            $teacherMain = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Teacher Main',
                'email' => 'tmain@camp.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $teacherMain->assignRole('class_teacher');

            $coordinatorMain = User::query()->create([
                'default_campus_id' => $mainCampus->id,
                'name' => 'Coordinator Main Only',
                'email' => 'cmain@camp.test',
                'password' => Hash::make('Secret@123'),
                'is_active' => true,
            ]);
            $coordinatorMain->assignRole('academic_coordinator');

            $session = app(AcademicSessionService::class)->createSession([
                'session_code' => '2026-27',
                'name' => '2026-27',
                'starts_on' => '2026-04-01',
                'ends_on' => '2027-03-31',
                'is_current' => true,
            ]);
            $unit = AcademicUnit::query()->create([
                'unit_type' => 'class',
                'code' => 'CLS-1',
                'name' => 'Class 1',
                'display_order' => 1,
            ]);

            /** @var SectionService $sectionService */
            $sectionService = app(SectionService::class);
            $mainSection = $sectionService->save([
                'campus_id' => $mainCampus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'MAIN-A',
            ]);
            $juniorSection = $sectionService->save([
                'campus_id' => $juniorCampus->id,
                'academic_session_id' => $session->id,
                'academic_unit_id' => $unit->id,
                'name' => 'JUNIOR-A',
            ]);

            /** @var AcademicCalendarService $calService */
            $calService = app(AcademicCalendarService::class);
            $globalEvent = $calService->saveEvent([
                'academic_session_id' => $session->id,
                'campus_id' => null,
                'title' => 'Republic Day',
                'event_type' => 'holiday',
                'starts_on' => '2027-01-26',
                'ends_on' => '2027-01-26',
            ]);
            $mainEvent = $calService->saveEvent([
                'academic_session_id' => $session->id,
                'campus_id' => $mainCampus->id,
                'title' => 'Main PTM',
                'event_type' => 'ptm',
                'starts_on' => '2026-10-10',
                'ends_on' => '2026-10-10',
            ]);
            $juniorEvent = $calService->saveEvent([
                'academic_session_id' => $session->id,
                'campus_id' => $juniorCampus->id,
                'title' => 'Junior PTM',
                'event_type' => 'ptm',
                'starts_on' => '2026-10-17',
                'ends_on' => '2026-10-17',
            ]);

            app(LockAcademicPeriodAction::class)->execute(
                sessionId: (int) $session->id,
                lockScope: AcademicPeriodLock::SCOPE_ATTENDANCE,
                actorUserId: (int) $schoolAdmin->id,
                actorRole: 'school_admin',
                campusId: (int) $juniorCampus->id,
            );

            // RBAC Policy assertions aligned with docs/05-role-permission-matrix.md
            expect($accountant->can('viewAny', Board::class))->toBeTrue();
            expect($accountant->can('create', Board::class))->toBeFalse();
            expect($teacherMain->can('viewAny', Section::class))->toBeTrue();
            expect($teacherMain->can('create', Section::class))->toBeFalse();
            expect($coordinatorMain->can('update', $mainSection))->toBeTrue();
            expect($coordinatorMain->can('update', $juniorSection))->toBeFalse();
            expect($coordinatorMain->can('view', $juniorEvent))->toBeFalse();
            expect($schoolAdmin->can('update', $juniorSection))->toBeTrue();
            expect($schoolAdmin->can('create', AcademicPeriodLock::class))->toBeTrue();
            expect($teacherMain->can('create', AcademicPeriodLock::class))->toBeFalse();

            // Safeguard #4: accessibleCampuses restricts options for campus-bound Coordinator
            /** @var ActiveCampusContext $campusContext */
            $campusContext = app(ActiveCampusContext::class);
            expect($campusContext->accessibleCampuses($coordinatorMain)->pluck('code')->all())->toBe(['MAIN']);
            expect($campusContext->accessibleCampuses($schoolAdmin)->pluck('code')->all())->toContain('MAIN', 'JUNIOR');

            // Switch ActiveCampusContext for School Admin and verify Filament Resource queries switch dynamically
            $this->actingAs($schoolAdmin, 'web');
            $campusContext->setActiveCampusId((int) $mainCampus->id, $schoolAdmin);

            expect(SectionResource::getEloquentQuery()->pluck('name')->all())->toBe(['MAIN-A']);
            expect(AcademicCalendarEventResource::getEloquentQuery()->pluck('id')->all())
                ->toContain($globalEvent->id, $mainEvent->id)
                ->not->toContain($juniorEvent->id);
            expect(AcademicPeriodLockResource::getEloquentQuery()->count())->toBe(0);

            $campusContext->setActiveCampusId((int) $juniorCampus->id, $schoolAdmin);
            expect(SectionResource::getEloquentQuery()->pluck('name')->all())->toBe(['JUNIOR-A']);
            expect(AcademicCalendarEventResource::getEloquentQuery()->pluck('id')->all())
                ->toContain($globalEvent->id, $juniorEvent->id)
                ->not->toContain($mainEvent->id);
            expect(AcademicPeriodLockResource::getEloquentQuery()->count())->toBe(1);

            // Sanctum API GET /api/v1/calendar/events scoping
            $token = $teacherMain->createToken('pwa')->plainTextToken;
            tenancy()->end();
            app('auth')->forgetGuards();

            $resMain = $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->getJson("http://{$domain}/api/v1/calendar/events");

            $resMain->assertStatus(200)
                ->assertJsonPath('data.campus_id', $mainCampus->id);
            $titles = collect($resMain->json('data.events'))->pluck('title')->all();
            expect($titles)->toContain('Republic Day', 'Main PTM')->not->toContain('Junior PTM');

            // Unauthorized campus_id parameter returns 403
            $this->withHeaders(['Authorization' => "Bearer {$token}"])
                ->getJson("http://{$domain}/api/v1/calendar/events?campus_id={$juniorCampus->id}")
                ->assertStatus(403);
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

                foreach ($dbs as $dbName) {
                    $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
                }
            }
        }
    });
});
