<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ConsentsRelationManager extends RelationManager
{
    protected static string $relationship = 'parentalConsents';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('consent_category')->badge(),
                TextColumn::make('channel')->badge(),
                IconColumn::make('is_granted')->label('Granted')->boolean(),
                TextColumn::make('policy_version')->label('Policy'),
                TextColumn::make('verification_method')->label('Method'),
                TextColumn::make('granted_at')->dateTime()->placeholder('—'),
                TextColumn::make('revoked_at')->dateTime()->placeholder('—'),
            ]);
    }
}
