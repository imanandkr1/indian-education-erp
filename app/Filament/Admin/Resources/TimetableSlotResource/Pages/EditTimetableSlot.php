<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\TimetableSlotResource\Pages;

use App\Filament\Admin\Resources\TimetableSlotResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Exceptions\TimetableConflictException;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Services\TimetableService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditTimetableSlot extends EditRecord
{
    protected static string $resource = TimetableSlotResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TimetableSlot $record */
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        try {
            return app(TimetableService::class)->saveSlot(
                attributes: $data,
                existing: $record,
                actorUserId: $tenantUser !== null ? (int) $tenantUser->id : null,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (TimetableConflictException|PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.period_number' => $e->getMessage()]);
        }
    }
}
