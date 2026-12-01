<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PromotionRuleResource\Pages;

use App\Filament\Admin\Resources\PromotionRuleResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\PromotionRule;
use App\Modules\Academic\Services\PromotionRuleService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EditPromotionRule extends EditRecord
{
    protected static string $resource = PromotionRuleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PromotionRule $record */
        try {
            return app(PromotionRuleService::class)->save($data, $record);
        } catch (PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.from_academic_unit_id' => $e->getMessage()]);
        }
    }
}
