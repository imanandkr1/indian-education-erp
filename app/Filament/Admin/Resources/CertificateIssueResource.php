<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\CertificateIssueResource\Pages;
use App\Modules\Student\Actions\RequestCertificateCancellationAction;
use App\Modules\Student\Models\Tenant\CertificateIssue;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

class CertificateIssueResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = CertificateIssue::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 26;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('serial_number')->badge()->searchable()->sortable(),
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('student.admission_number')->label('Admission #')->searchable(),
                TextColumn::make('student.full_name')->label('Student')->searchable(),
                TextColumn::make('template.certificate_type')->label('Type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('issued_at')->dateTime()->sortable(),
                TextColumn::make('cancelled_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'issued' => 'Issued',
                        'cancelled' => 'Cancelled',
                        'reissued' => 'Reissued',
                    ]),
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
                Action::make('requestCancellation')
                    ->label('Request Cancellation (Maker-Checker)')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (CertificateIssue $record): bool => $record->status === 'issued'
                        && (static::currentTenantUser()?->can('update', $record) ?? false))
                    ->schema([
                        Textarea::make('reason')->label('Mandatory Cancellation Reason')->required(),
                    ])
                    ->action(function (CertificateIssue $record, array $data, RequestCertificateCancellationAction $cancelAction): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $approvalId = $cancelAction->execute($record, (int) $actor->id, (string) $data['reason']);
                            Notification::make()
                                ->title("Certificate cancellation request #{$approvalId} submitted.")
                                ->info()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCertificateIssues::route('/'),
        ];
    }
}
