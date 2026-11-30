<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\PlatformAuditLogResource\Pages;

use App\Filament\Platform\Resources\PlatformAuditLogResource;
use App\Modules\IAM\Services\AuditVerificationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPlatformAuditLogs extends ListRecords
{
    protected static string $resource = PlatformAuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verifyChain')
                ->label('Verify SHA-256 Chain')
                ->icon('heroicon-o-finger-print')
                ->action(function (AuditVerificationService $verifier): void {
                    $result = $verifier->verifyCentral();
                    Notification::make()
                        ->title($result['valid']
                            ? sprintf('Central chain verified (%d rows)', $result['checked_rows'])
                            : ($result['error'] ?? 'Verification failed'))
                        ->status($result['valid'] ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
