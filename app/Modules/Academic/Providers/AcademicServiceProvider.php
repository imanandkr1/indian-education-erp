<?php

declare(strict_types=1);

namespace App\Modules\Academic\Providers;

use App\Modules\Academic\Handlers\UnlockAcademicPeriodApprovalHandler;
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
use App\Modules\Academic\Policies\AcademicCalendarEventPolicy;
use App\Modules\Academic\Policies\AcademicPeriodLockPolicy;
use App\Modules\Academic\Policies\AcademicSessionPolicy;
use App\Modules\Academic\Policies\AcademicUnitPolicy;
use App\Modules\Academic\Policies\BoardPolicy;
use App\Modules\Academic\Policies\GradingScalePolicy;
use App\Modules\Academic\Policies\PromotionRulePolicy;
use App\Modules\Academic\Policies\SectionPolicy;
use App\Modules\Academic\Policies\SubjectGroupPolicy;
use App\Modules\Academic\Policies\SubjectPolicy;
use App\Modules\Academic\Services\AcademicCalendarService;
use App\Modules\Academic\Services\AcademicLockService;
use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\Academic\Services\AcademicUnitService;
use App\Modules\Academic\Services\GradingScaleService;
use App\Modules\Academic\Services\PromotionRuleService;
use App\Modules\Academic\Services\SectionService;
use App\Modules\Academic\Services\SessionRolloverQueryService;
use App\Modules\Academic\Services\SubjectAllocationService;
use App\Modules\IAM\Services\ApprovalService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AcademicServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AcademicLockService::class);
        $this->app->singleton(AcademicUnitService::class);
        $this->app->singleton(AcademicSessionService::class);
        $this->app->singleton(GradingScaleService::class);
        $this->app->singleton(SectionService::class);
        $this->app->singleton(PromotionRuleService::class);
        $this->app->singleton(AcademicCalendarService::class);
        $this->app->singleton(SubjectAllocationService::class);
        $this->app->singleton(AcademicLookupService::class);
        $this->app->singleton(SessionRolloverQueryService::class);
    }

    public function boot(ApprovalService $approvalService): void
    {
        Gate::policy(Board::class, BoardPolicy::class);
        Gate::policy(AcademicSession::class, AcademicSessionPolicy::class);
        Gate::policy(AcademicUnit::class, AcademicUnitPolicy::class);
        Gate::policy(Section::class, SectionPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(SubjectGroup::class, SubjectGroupPolicy::class);
        Gate::policy(GradingScale::class, GradingScalePolicy::class);
        Gate::policy(PromotionRule::class, PromotionRulePolicy::class);
        Gate::policy(AcademicCalendarEvent::class, AcademicCalendarEventPolicy::class);
        Gate::policy(AcademicPeriodLock::class, AcademicPeriodLockPolicy::class);

        $approvalService->registerHandler(
            AcademicLockService::UNLOCK_ACTION_TYPE,
            UnlockAcademicPeriodApprovalHandler::class,
        );
    }
}
