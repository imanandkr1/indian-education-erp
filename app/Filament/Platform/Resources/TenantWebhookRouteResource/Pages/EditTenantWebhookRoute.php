<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantWebhookRouteResource\Pages;

use App\Filament\Platform\Resources\TenantWebhookRouteResource;
use Filament\Resources\Pages\EditRecord;

class EditTenantWebhookRoute extends EditRecord
{
    protected static string $resource = TenantWebhookRouteResource::class;
}
