<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicUnitResource\Pages;

use App\Filament\Admin\Resources\AcademicUnitResource;
use App\Modules\Academic\Exceptions\CyclicAcademicUnitException;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Services\AcademicUnitService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditAcademicUnit extends EditRecord
{
    protected static string $resource = AcademicUnitResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AcademicUnit $record */
        try {
            return app(AcademicUnitService::class)->update($record, $data);
        } catch (CyclicAcademicUnitException $e) {
            throw ValidationException::withMessages(['data.parent_unit_id' => $e->getMessage()]);
        }
    }
}
