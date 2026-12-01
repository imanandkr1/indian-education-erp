<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\GradingScaleResource\Pages;

use App\Filament\Admin\Resources\GradingScaleResource;
use App\Modules\Academic\Exceptions\OverlappingGradingBandException;
use App\Modules\Academic\Models\Tenant\GradingScale;
use App\Modules\Academic\Models\Tenant\GradingScaleBand;
use App\Modules\Academic\Services\GradingScaleService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditGradingScale extends EditRecord
{
    protected static string $resource = GradingScaleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var GradingScale $record */
        $record = $this->getRecord();
        $data['bands'] = $record->bands()
            ->orderByDesc('min_percentage')
            ->get()
            ->map(static fn (GradingScaleBand $band): array => [
                'min_percentage' => (string) $band->min_percentage,
                'max_percentage' => (string) $band->max_percentage,
                'grade_label' => $band->grade_label,
                'grade_point' => $band->grade_point !== null ? (string) $band->grade_point : null,
                'remark' => $band->remark,
                'is_passing' => (bool) $band->is_passing,
            ])
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var GradingScale $record */
        /** @var list<array<string, mixed>> $bands */
        $bands = array_values((array) ($data['bands'] ?? []));
        unset($data['bands']);

        try {
            return app(GradingScaleService::class)->saveScaleWithBands($data, $bands, $record);
        } catch (OverlappingGradingBandException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.bands' => $e->getMessage()]);
        }
    }
}
