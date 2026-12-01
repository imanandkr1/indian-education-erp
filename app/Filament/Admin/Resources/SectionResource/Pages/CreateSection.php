<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SectionResource\Pages;

use App\Filament\Admin\Resources\SectionResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Services\SectionService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateSection extends CreateRecord
{
    protected static string $resource = SectionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SectionService::class)->save($data);
        } catch (PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.name' => $e->getMessage()]);
        }
    }
}
