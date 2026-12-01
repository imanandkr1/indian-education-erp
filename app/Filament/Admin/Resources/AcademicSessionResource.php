<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AcademicSessionResource\Pages;
use App\Filament\Admin\Resources\AcademicSessionResource\RelationManagers\TermsRelationManager;
use App\Modules\Academic\Actions\LockAcademicPeriodAction;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Services\AcademicSessionService;
use App\Modules\IAM\Models\Tenant\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class AcademicSessionResource extends Resource
{
    protected static ?string $model = AcademicSession::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?int $navigationSort = 11;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('session_code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(80),
            DatePicker::make('starts_on')->required()->native(false),
            DatePicker::make('ends_on')->required()->native(false),
            Toggle::make('is_current')
                ->label('Set as Active Session')
                ->helperText('Activating a session marks all other sessions inactive atomically.')
                ->default(false)
                ->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('session_code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('starts_on')->date()->sortable(),
                TextColumn::make('ends_on')->date()->sortable(),
                IconColumn::make('is_current')->label('Current')->boolean(),
                IconColumn::make('is_locked')->label('Locked')->boolean(),
                TextColumn::make('terms_count')->counts('terms')->label('Terms'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (AcademicSession $record): bool => !$record->is_locked),
                Action::make('activate')
                    ->label('Activate')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (AcademicSession $record): bool => !$record->is_current
                        && !$record->is_locked
                        && (auth('web')->user()?->can('activate', $record) ?? false))
                    ->action(function (AcademicSession $record, AcademicSessionService $service): void {
                        try {
                            /** @var User $actor */
                            $actor = auth('web')->user();
                            $service->activate($record, (int) $actor->id, $actor->getRoleNames()->first());
                            Notification::make()->title("Activated session {$record->session_code}")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('lockSession')
                    ->label('Lock Session')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (AcademicSession $record): bool => !$record->is_locked
                        && (auth('web')->user()?->hasPermissionTo('academics.lock_manage') ?? false))
                    ->action(function (AcademicSession $record, LockAcademicPeriodAction $lockAction): void {
                        try {
                            /** @var User $actor */
                            $actor = auth('web')->user();
                            $lockAction->execute(
                                sessionId: (int) $record->id,
                                lockScope: AcademicPeriodLock::SCOPE_SESSION_ALL,
                                actorUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                            );
                            Notification::make()->title("Locked session {$record->session_code}")->warning()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TermsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAcademicSessions::route('/'),
            'create' => Pages\CreateAcademicSession::route('/create'),
            'edit' => Pages\EditAcademicSession::route('/{record}/edit'),
        ];
    }
}
