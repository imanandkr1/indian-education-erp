<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('academicSession.session_code')->label('Session')->sortable(),
                TextColumn::make('academicUnit.name')->label('Class / Unit'),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('roll_number')->placeholder('—'),
                TextColumn::make('enrollment_status')->badge(),
                TextColumn::make('enrolled_on')->date(),
                TextColumn::make('closed_on')->date()->placeholder('—'),
            ]);
    }
}
