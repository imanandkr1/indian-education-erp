<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\TimetableSlotResource\Pages;

use App\Filament\Admin\Resources\TimetableSlotResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Exceptions\TimetableConflictException;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateTimetableSlot extends CreateRecord
{
    protected static string $resource = TimetableSlotResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        try {
            return app(TimetableService::class)->saveSlot(
                attributes: $data,
                existing: null,
                actorUserId: $tenantUser !== null ? (int) $tenantUser->id : null,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (TimetableConflictException|PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.period_number' => $e->getMessage()]);
        }
    }
}
