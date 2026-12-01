<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GradingScaleResource\Pages;

use App\Filament\Admin\Resources\GradingScaleResource;
use App\Modules\Academic\Exceptions\OverlappingGradingBandException;
use App\Modules\Academic\Services\GradingScaleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateGradingScale extends CreateRecord
{
    protected static string $resource = GradingScaleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var list<array<string, mixed>> $bands */
        $bands = array_values((array) ($data['bands'] ?? []));
        unset($data['bands']);

        try {
            return app(GradingScaleService::class)->saveScaleWithBands($data, $bands);
        } catch (OverlappingGradingBandException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.bands' => $e->getMessage()]);
        }
    }
}
