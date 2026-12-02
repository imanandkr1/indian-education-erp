<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AdmissionApplicationResource\Pages;

use App\Filament\Admin\Resources\AdmissionApplicationResource;
use App\Modules\Student\Services\AdmissionsService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateAdmissionApplication extends CreateRecord
{
    protected static string $resource = AdmissionApplicationResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AdmissionsService::class)->createApplication($data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.campus_id' => $e->getMessage()]);
        }
    }
}
