<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\PromotionRuleResource\Pages;

use App\Filament\Admin\Resources\PromotionRuleResource;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Services\PromotionRuleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreatePromotionRule extends CreateRecord
{
    protected static string $resource = PromotionRuleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PromotionRuleService::class)->save($data);
        } catch (PeriodLockedException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.from_academic_unit_id' => $e->getMessage()]);
        }
    }
}
