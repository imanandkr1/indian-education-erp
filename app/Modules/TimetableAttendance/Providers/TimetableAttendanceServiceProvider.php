<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Providers;

use App\Modules\IAM\Services\ApprovalService;
use App\Modules\TimetableAttendance\Actions\RequestPostLockAttendanceEditAction;
use App\Modules\TimetableAttendance\Handlers\ApplyPostLockAttendanceApprovalHandler;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use App\Modules\TimetableAttendance\Models\Tenant\OfflineSyncBatch;
use App\Modules\TimetableAttendance\Models\Tenant\StaffAttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Policies\AttendanceSessionPolicy;
use App\Modules\TimetableAttendance\Policies\OfflineSyncBatchPolicy;
use App\Modules\TimetableAttendance\Policies\StaffAttendanceRecordPolicy;
use App\Modules\TimetableAttendance\Policies\StaffLeaveRequestPolicy;
use App\Modules\TimetableAttendance\Policies\SubstitutionAssignmentPolicy;
use App\Modules\TimetableAttendance\Policies\TimetableSlotPolicy;
use App\Modules\TimetableAttendance\Services\AttendanceQueryService;
use App\Modules\TimetableAttendance\Services\SubstituteAllocatorService;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class TimetableAttendanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TimetableService::class);
        $this->app->singleton(SubstituteAllocatorService::class);
        $this->app->singleton(AttendanceQueryService::class);
    }

    public function boot(ApprovalService $approvalService): void
    {
        Gate::policy(TimetableSlot::class, TimetableSlotPolicy::class);
        Gate::policy(StaffLeaveRequest::class, StaffLeaveRequestPolicy::class);
        Gate::policy(StaffAttendanceRecord::class, StaffAttendanceRecordPolicy::class);
        Gate::policy(SubstitutionAssignment::class, SubstitutionAssignmentPolicy::class);
        Gate::policy(AttendanceSession::class, AttendanceSessionPolicy::class);
        Gate::policy(OfflineSyncBatch::class, OfflineSyncBatchPolicy::class);

        $approvalService->registerHandler(
            RequestPostLockAttendanceEditAction::ACTION_TYPE,
            ApplyPostLockAttendanceApprovalHandler::class,
        );
    }
}
