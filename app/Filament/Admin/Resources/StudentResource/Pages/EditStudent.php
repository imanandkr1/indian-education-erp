<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\Pages;

use App\Filament\Admin\Resources\StudentResource;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Services\StudentQueryService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Student $record */
        $apaar = array_key_exists('apaar_id', $data) ? $data['apaar_id'] : null;
        unset($data['apaar_id'], $data['apaar_id_hash']);

        $record->update($data);

        if (is_string($apaar) && trim($apaar) !== '') {
            return app(StudentQueryService::class)->assignApaarId($record, $apaar);
        }

        return $record->refresh();
    }
}
