<?php

declare(strict_types=1);

namespace App\Modules\TimetableAttendance\Policies;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Services\StaffQueryService;
use App\Modules\TimetableAttendance\Models\Tenant\StaffLeaveRequest;
use App\Support\Tenancy\ActiveCampusContext;

class StaffLeaveRequestPolicy
{
    public function __construct(
        private readonly ActiveCampusContext $campusContext,
        private readonly StaffQueryService $staffQueryService,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['staff.view', 'staff_leave.request', 'staff_leave.approve']);
    }

    public function view(User $user, ?StaffLeaveRequest $leave = null): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($leave === null) {
            return true;
        }

        $staff = $this->staffQueryService->findByUserId((int) $user->id);
        if ($staff !== null && $staff['id'] === (int) $leave->staff_member_id) {
            return true;
        }

        return $this->campusContext->userCanAccessCampus((int) $leave->campus_id, $user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('staff_leave.request');
    }

    public function approve(User $user, StaffLeaveRequest $leave): bool
    {
        if (!$user->hasPermissionTo('staff_leave.approve')) {
            return false;
        }

        return $this->campusContext->userCanAccessCampus((int) $leave->campus_id, $user);
    }

    public function update(User $user, ?StaffLeaveRequest $leave = null): bool
    {
        return false;
    }

    public function delete(User $user, ?StaffLeaveRequest $leave = null): bool
    {
        return false;
    }
}
