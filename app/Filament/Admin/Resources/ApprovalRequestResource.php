<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ApprovalRequestResource\Pages;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\ApprovalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ApprovalRequestResource extends Resource
{
    protected static ?string $model = ApprovalRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static string|UnitEnum|null $navigationGroup = 'Access & Security';

    protected static ?string $navigationLabel = 'Maker-Checker Inbox';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('action_type')->badge()->searchable(),
                TextColumn::make('maker.name')->label('Maker'),
                TextColumn::make('checker.name')->label('Checker')->placeholder('Pending'),
                TextColumn::make('status')->badge(),
                TextColumn::make('maker_reason')->limit(40),
                TextColumn::make('decided_at')->dateTime(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (ApprovalRequest $record): bool => $record->status === ApprovalRequest::STATUS_PENDING
                        && (int) $record->maker_user_id !== (int) auth('web')->id())
                    ->schema([
                        Textarea::make('checker_reason')->label('Approval Reason')->required(),
                    ])
                    ->action(function (ApprovalRequest $record, array $data, ApprovalService $approvalService): void {
                        /** @var User $checker */
                        $checker = auth('web')->user();
                        $approvalService->approve($record, $checker, (string) $data['checker_reason']);
                        Notification::make()->title('Request approved and audited')->success()->send();
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->color('danger')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (ApprovalRequest $record): bool => $record->status === ApprovalRequest::STATUS_PENDING
                        && (int) $record->maker_user_id !== (int) auth('web')->id())
                    ->schema([
                        Textarea::make('checker_reason')->label('Rejection Reason')->required(),
                    ])
                    ->action(function (ApprovalRequest $record, array $data, ApprovalService $approvalService): void {
                        /** @var User $checker */
                        $checker = auth('web')->user();
                        $approvalService->reject($record, $checker, (string) $data['checker_reason']);
                        Notification::make()->title('Request rejected and audited')->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalRequests::route('/'),
        ];
    }
}
