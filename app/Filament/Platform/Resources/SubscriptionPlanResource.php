<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\SubscriptionPlanResource\Pages;
use App\Modules\Platform\Models\Central\SubscriptionPlan;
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

class SubscriptionPlanResource extends Resource
{
    protected static ?string $model = SubscriptionPlan::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Commercial';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(40)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->maxLength(100),
            Select::make('billing_cycle')
                ->options(['monthly' => 'Monthly', 'annual' => 'Annual', 'custom' => 'Custom'])
                ->default('annual')
                ->required(),
            TextInput::make('base_price_paisa')->numeric()->required()->default(0),
            TextInput::make('per_student_paisa')->numeric()->required()->default(0),
            TextInput::make('max_students')->numeric()->required()->default(2000),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('billing_cycle')->badge(),
                TextColumn::make('base_price_paisa')->label('Base (Paisa)')->numeric(),
                TextColumn::make('per_student_paisa')->label('Per Student (Paisa)')->numeric(),
                TextColumn::make('max_students')->numeric(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptionPlans::route('/'),
            'create' => Pages\CreateSubscriptionPlan::route('/create'),
            'edit' => Pages\EditSubscriptionPlan::route('/{record}/edit'),
        ];
    }
}
