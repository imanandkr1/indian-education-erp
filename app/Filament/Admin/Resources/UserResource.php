<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UserResource\Pages;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Platform\Models\Tenant\Campus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Access & Security';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('email')->email()->maxLength(160)->unique(ignoreRecord: true),
            TextInput::make('phone')->maxLength(20)->unique(ignoreRecord: true),
            TextInput::make('password')
                ->password()
                ->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Select::make('default_campus_id')
                ->label('Default Campus')
                ->options(fn () => Campus::query()->pluck('name', 'id')->all()),
            Select::make('roles')
                ->relationship('roles', 'name')
                ->multiple()
                ->preload(),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')
                    ->label('Email (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('email', $state)),
                TextColumn::make('phone')
                    ->label('Phone (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('phone', $state)),
                TextColumn::make('roles.name')->badge(),
                TextColumn::make('defaultCampus.code')->label('Campus'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('revealPhone')
                    ->label('View Full Contact')
                    ->icon('heroicon-o-eye')
                    ->modalDescription('Accessing unmasked PII is recorded permanently in the tamper-evident SHA-256 audit log.')
                    ->schema([
                        Textarea::make('reveal_reason')
                            ->label('Mandatory Audit Reason')
                            ->required(),
                    ])
                    ->visible(fn (User $record): bool => filled($record->phone))
                    ->action(function (User $record, array $data, PiiRevealService $revealService): void {
                        /** @var User $actor */
                        $actor = auth('web')->user();
                        $full = $revealService->reveal(
                            actor: $actor,
                            subjectType: User::class,
                            subjectId: (int) $record->id,
                            fieldName: 'phone',
                            rawValue: (string) $record->phone,
                            revealReason: (string) $data['reveal_reason'],
                        );

                        Notification::make()
                            ->title('Full Contact Revealed (Audited)')
                            ->body("Phone: {$full}")
                            ->info()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
