<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicUnitResource\Pages;

use App\Filament\Admin\Resources\AcademicUnitResource;
use App\Modules\Academic\Exceptions\CyclicAcademicUnitException;
use App\Modules\Academic\Services\AcademicUnitService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateAcademicUnit extends CreateRecord
{
    protected static string $resource = AcademicUnitResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AcademicUnitService::class)->create($data);
        } catch (CyclicAcademicUnitException $e) {
            throw ValidationException::withMessages(['data.parent_unit_id' => $e->getMessage()]);
        }
    }
}
