<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AcademicPeriodLockResource\Pages;
use App\Modules\Academic\Actions\RequestAcademicPeriodUnlockAction;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class AcademicPeriodLockResource extends Resource
{
    protected static ?string $model = AcademicPeriodLock::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    protected static string|UnitEnum|null $navigationGroup = 'Academic Setup';

    protected static ?string $navigationLabel = 'Academic Period Locks';

    protected static ?int $navigationSort = 19;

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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (!tenancy()->initialized) {
            return $query;
        }

        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;
        $activeCampusId = app(ActiveCampusContext::class)->getActiveCampusId($tenantUser);

        if ($activeCampusId !== null) {
            $query->where(function (Builder $sub) use ($activeCampusId): void {
                $sub->whereNull('campus_id')->orWhere('campus_id', $activeCampusId);
            });
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('academicSession.session_code')->label('Session')->sortable(),
                TextColumn::make('term.name')->label('Term')->placeholder('Whole Session'),
                TextColumn::make('campus.code')->label('Campus')->placeholder('All Campuses')->badge(),
                TextColumn::make('lock_scope')->badge(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('lockedBy.name')->label('Locked By'),
                TextColumn::make('locked_at')->dateTime(),
                TextColumn::make('unlockedBy.name')->label('Unlocked By')->placeholder('—'),
                TextColumn::make('unlocked_at')->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('requestUnlock')
                    ->label('Request Unlock (Maker-Checker)')
                    ->icon('heroicon-o-lock-open')
                    ->color('warning')
                    ->visible(fn (AcademicPeriodLock $record): bool => auth('web')->user()?->can('requestUnlock', $record) ?? false)
                    ->schema([
                        Textarea::make('maker_reason')
                            ->label('Mandatory Unlock Justification')
                            ->required(),
                    ])
                    ->action(function (AcademicPeriodLock $record, array $data, RequestAcademicPeriodUnlockAction $unlockAction): void {
                        try {
                            /** @var User $actor */
                            $actor = auth('web')->user();
                            $requestId = $unlockAction->execute($record, (int) $actor->id, (string) $data['maker_reason']);
                            Notification::make()
                                ->title("Unlock request #{$requestId} submitted")
                                ->body('A distinct Principal / Academic Coordinator must approve it in Maker-Checker Inbox.')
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
            'index' => Pages\ListAcademicPeriodLocks::route('/'),
        ];
    }
}
