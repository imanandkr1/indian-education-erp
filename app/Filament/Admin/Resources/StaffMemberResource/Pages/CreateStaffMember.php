<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffMemberResource\Pages;

use App\Filament\Admin\Resources\StaffMemberResource;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Services\StaffDirectoryService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateStaffMember extends CreateRecord
{
    protected static string $resource = StaffMemberResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        try {
            return app(StaffDirectoryService::class)->save(
                attributes: $data,
                existing: null,
                actorUserId: $tenantUser?->id,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.staff_code' => $e->getMessage()]);
        }
    }
}
