<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffMemberResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class QualificationsRelationManager extends RelationManager
{
    protected static string $relationship = 'qualifications';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('degree')->required()->maxLength(120),
            TextInput::make('institution_name')->required()->maxLength(180),
            TextInput::make('completion_year')->numeric()->minValue(1950)->maxValue(2100)->nullable(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('degree')->searchable(),
                TextColumn::make('institution_name')->searchable(),
                TextColumn::make('completion_year')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
