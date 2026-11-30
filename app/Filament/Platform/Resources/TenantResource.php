<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\TenantResource\Pages;
use App\Modules\IAM\Models\Central\PlatformUser;
use App\Modules\Platform\Actions\AllocateMessageCreditsAction;
use App\Modules\Platform\Actions\RunTenantMigrationsAction;
use App\Modules\Platform\Models\Central\Organisation;
use App\Modules\Platform\Models\Central\Tenant;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|UnitEnum|null $navigationGroup = 'Tenancy';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('organisation_id')
                ->label('Organisation')
                ->options(fn () => Organisation::on('central')->pluck('name', 'id')->all())
                ->searchable(),
            TextInput::make('name')->required()->maxLength(160),
            TextInput::make('slug')->required()->maxLength(64)->unique(ignoreRecord: true),
            TextInput::make('domain')
                ->label('Primary Subdomain / Host')
                ->required()
                ->visibleOn('create'),
            Select::make('tenancy_mode')
                ->options(['saas' => 'SaaS', 'standalone' => 'Standalone'])
                ->default('saas')
                ->required(),
            Select::make('status')
                ->options([
                    'provisioning' => 'Provisioning',
                    'active' => 'Active',
                    'suspended' => 'Suspended',
                    'archived' => 'Archived',
                ])
                ->default('active')
                ->visibleOn('edit')
                ->required(),
            Toggle::make('is_demo_sandbox')->default(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('slug')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('tenancy_db_name')->label('Database'),
                TextColumn::make('tenancy_mode')->badge(),
                TextColumn::make('status')->badge(),
                IconColumn::make('is_demo_sandbox')->boolean()->label('Sandbox'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('runMigrations')
                    ->label('Migrate DB')
                    ->icon('heroicon-o-circle-stack')
                    ->action(function (Tenant $record, RunTenantMigrationsAction $action): void {
                        $exitCode = $action->execute($record->id, resume: true);
                        Notification::make()
                            ->title($exitCode === 0 ? 'Migrations completed' : 'Migration error — inspect runs log')
                            ->status($exitCode === 0 ? 'success' : 'danger')
                            ->send();
                    }),
                Action::make('allocateCredits')
                    ->label('Grant Credits')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->schema([
                        TextInput::make('credits_allocated')->numeric()->required()->minValue(1)->default(500),
                        Select::make('allocation_type')
                            ->options(['trial' => 'Trial', 'manual_grant' => 'Manual Grant', 'wallet_topup' => 'Wallet Topup'])
                            ->default('manual_grant')
                            ->required(),
                    ])
                    ->action(function (Tenant $record, array $data, AllocateMessageCreditsAction $action): void {
                        /** @var PlatformUser $actor */
                        $actor = auth('platform')->user();
                        $action->execute(
                            tenantId: $record->id,
                            creditsAllocated: (int) $data['credits_allocated'],
                            allocatedByPlatformUserId: (int) $actor->id,
                            allocationType: (string) $data['allocation_type'],
                        );
                        Notification::make()->title('Message credits granted')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
