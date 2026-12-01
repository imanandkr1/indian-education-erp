<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicCalendarEventResource\Pages;

use App\Filament\Admin\Resources\AcademicCalendarEventResource;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicCalendarEvent;
use App\Modules\Academic\Services\AcademicCalendarService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditAcademicCalendarEvent extends EditRecord
{
    protected static string $resource = AcademicCalendarEventResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AcademicCalendarEvent $record */
        try {
            return app(AcademicCalendarService::class)->saveEvent($data, $record);
        } catch (InvalidAcademicDateRangeException|PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.starts_on' => $e->getMessage()]);
        }
    }
}
