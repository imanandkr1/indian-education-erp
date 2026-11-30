<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AuditLogResource\Pages;

use App\Filament\Admin\Resources\AuditLogResource;
use App\Modules\IAM\Services\AuditVerificationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verifyChain')
                ->label('Verify SHA-256 Chain')
                ->icon('heroicon-o-finger-print')
                ->action(function (AuditVerificationService $verifier): void {
                    $result = $verifier->verifyActiveTenant();
                    Notification::make()
                        ->title($result['valid']
                            ? sprintf('Tenant audit chain verified (%d rows)', $result['checked_rows'])
                            : ($result['error'] ?? 'Verification failed'))
                        ->status($result['valid'] ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
