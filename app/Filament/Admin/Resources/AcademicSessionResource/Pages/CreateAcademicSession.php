<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicSessionResource\Pages;

use App\Filament\Admin\Resources\AcademicSessionResource;
use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Services\AcademicSessionService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateAcademicSession extends CreateRecord
{
    protected static string $resource = AcademicSessionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AcademicSessionService::class)->createSession($data);
        } catch (InvalidAcademicDateRangeException $e) {
            throw ValidationException::withMessages(['data.ends_on' => $e->getMessage()]);
        }
    }
}
