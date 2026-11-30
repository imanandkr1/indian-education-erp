<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\TenantWebhookRouteResource\Pages;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Central\TenantWebhookRoute;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TenantWebhookRouteResource extends Resource
{
    protected static ?string $model = TenantWebhookRoute::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|UnitEnum|null $navigationGroup = 'Governance';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('tenant_id')
                ->label('Tenant Institution')
                ->options(fn () => Tenant::on('central')->pluck('name', 'id')->all())
                ->required()
                ->searchable(),
            TextInput::make('provider')->required()->maxLength(40),
            TextInput::make('external_routing_key')->required()->maxLength(128),
            TextInput::make('encrypted_webhook_secret')
                ->label('Webhook HMAC Secret (Stored Encrypted)')
                ->password()
                ->revealable()
                ->required()
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tenant.name')->label('Tenant')->searchable(),
                TextColumn::make('provider')->badge()->searchable(),
                TextColumn::make('external_routing_key')->searchable(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenantWebhookRoutes::route('/'),
            'create' => Pages\CreateTenantWebhookRoute::route('/create'),
            'edit' => Pages\EditTenantWebhookRoute::route('/{record}/edit'),
        ];
    }
}
