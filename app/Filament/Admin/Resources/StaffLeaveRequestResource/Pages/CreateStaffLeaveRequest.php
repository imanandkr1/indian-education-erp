<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffLeaveRequestResource\Pages;

use App\Filament\Admin\Resources\StaffLeaveRequestResource;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Actions\SubmitStaffLeaveAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateStaffLeaveRequest extends CreateRecord
{
    protected static string $resource = StaffLeaveRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        try {
            return app(SubmitStaffLeaveAction::class)->execute(
                staffMemberId: (int) $data['staff_member_id'],
                leaveType: (string) $data['leave_type'],
                startsOn: (string) $data['starts_on'],
                endsOn: (string) $data['ends_on'],
                reason: isset($data['reason']) ? (string) $data['reason'] : null,
                requestedByUserId: $tenantUser !== null ? (int) $tenantUser->id : 0,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.starts_on' => $e->getMessage()]);
        }
    }
}
