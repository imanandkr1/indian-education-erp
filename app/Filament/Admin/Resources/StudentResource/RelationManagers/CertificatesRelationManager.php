<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\RelationManagers;

use App\Modules\Student\Models\Tenant\CertificateIssue;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificatesRelationManager extends RelationManager
{
    protected static string $relationship = 'certificates';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('serial_number')->badge()->searchable(),
                TextColumn::make('template.certificate_type')->label('Type')->badge(),
                TextColumn::make('template.name')->label('Template'),
                TextColumn::make('status')->badge(),
                TextColumn::make('issued_at')->dateTime(),
            ])
            ->recordActions([
                Action::make('downloadPdf')
                    ->label('Download PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function (CertificateIssue $record): StreamedResponse {
                        return response()->streamDownload(
                            static function () use ($record): void {
                                echo (string) Storage::disk('tenant_s3')->get($record->s3_path);
                            },
                            "{$record->serial_number}.pdf",
                            ['Content-Type' => 'application/pdf'],
                        );
                    }),
            ]);
    }
}
