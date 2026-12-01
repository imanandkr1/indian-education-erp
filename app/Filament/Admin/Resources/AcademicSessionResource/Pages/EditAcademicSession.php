<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicSessionResource\Pages;

use App\Filament\Admin\Resources\AcademicSessionResource;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Services\AcademicSessionService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditAcademicSession extends EditRecord
{
    protected static string $resource = AcademicSessionResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AcademicSession $record */
        try {
            return app(AcademicSessionService::class)->updateSession($record, $data);
        } catch (InvalidAcademicDateRangeException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['data.ends_on' => $e->getMessage()]);
        }
    }
}
