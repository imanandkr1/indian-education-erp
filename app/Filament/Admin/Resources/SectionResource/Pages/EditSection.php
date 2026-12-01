<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SectionResource\Pages;

use App\Filament\Admin\Resources\SectionResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Services\SectionService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditSection extends EditRecord
{
    protected static string $resource = SectionResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Section $record */
        try {
            return app(SectionService::class)->save($data, $record);
        } catch (PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.name' => $e->getMessage()]);
        }
    }
}
