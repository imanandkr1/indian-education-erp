<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SubscriptionPlanResource\Pages;

use App\Filament\Platform\Resources\SubscriptionPlanResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSubscriptionPlan extends CreateRecord
{
    protected static string $resource = SubscriptionPlanResource::class;
}
