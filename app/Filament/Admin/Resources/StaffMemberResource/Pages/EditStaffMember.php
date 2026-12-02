<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffMemberResource\Pages;

use App\Filament\Admin\Resources\StaffMemberResource;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Services\StaffDirectoryService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditStaffMember extends EditRecord
{
    protected static string $resource = StaffMemberResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var StaffMember $record */
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        try {
            return app(StaffDirectoryService::class)->save(
                attributes: $data,
                existing: $record,
                actorUserId: $tenantUser?->id,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.staff_code' => $e->getMessage()]);
        }
    }
}
