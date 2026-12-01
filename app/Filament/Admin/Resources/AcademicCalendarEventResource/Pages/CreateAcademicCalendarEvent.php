<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicCalendarEventResource\Pages;

use App\Filament\Admin\Resources\AcademicCalendarEventResource;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Services\AcademicCalendarService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateAcademicCalendarEvent extends CreateRecord
{
    protected static string $resource = AcademicCalendarEventResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AcademicCalendarService::class)->saveEvent($data);
        } catch (InvalidAcademicDateRangeException|PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.starts_on' => $e->getMessage()]);
        }
    }
}
