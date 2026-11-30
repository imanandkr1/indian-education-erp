<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantWebhookRouteResource\Pages;

use App\Filament\Platform\Resources\TenantWebhookRouteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTenantWebhookRoutes extends ListRecords
{
    protected static string $resource = TenantWebhookRouteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
