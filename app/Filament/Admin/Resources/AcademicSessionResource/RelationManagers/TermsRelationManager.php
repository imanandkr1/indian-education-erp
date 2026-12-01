<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicSessionResource\RelationManagers;

use App\Modules\Academic\Exceptions\InvalidAcademicDateRangeException;
use App\Modules\Academic\Exceptions\PeriodLockedException;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\Academic\Services\AcademicSessionService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TermsRelationManager extends RelationManager
{
    protected static string $relationship = 'terms';

    public function isReadOnly(): bool
    {
        /** @var AcademicSession $session */
        $session = $this->getOwnerRecord();

        return (bool) $session->is_locked;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80),
            Select::make('term_type')
                ->options([
                    'annual' => 'Annual',
                    'term' => 'Term',
                    'quarter' => 'Quarter',
                    'semester' => 'Semester',
                    'trimester' => 'Trimester',
                ])
                ->default('term')
                ->required(),
            TextInput::make('display_order')->numeric()->minValue(1)->maxValue(20)->required(),
            DatePicker::make('starts_on')->required()->native(false),
            DatePicker::make('ends_on')->required()->native(false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('display_order')->label('#')->sortable(),
                TextColumn::make('name')->sortable(),
                TextColumn::make('term_type')->badge(),
                TextColumn::make('starts_on')->date(),
                TextColumn::make('ends_on')->date(),
                IconColumn::make('is_locked')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->using(function (array $data, AcademicSessionService $service): Term {
                        /** @var AcademicSession $session */
                        $session = $this->getOwnerRecord();

                        try {
                            return $service->saveTerm($session, $data);
                        } catch (InvalidAcademicDateRangeException|PeriodLockedException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (Term $record, array $data, AcademicSessionService $service): Term {
                        /** @var AcademicSession $session */
                        $session = $this->getOwnerRecord();

                        try {
                            return $service->saveTerm($session, $data, $record);
                        } catch (InvalidAcademicDateRangeException|PeriodLockedException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
                DeleteAction::make()
                    ->using(function (Term $record, AcademicSessionService $service): void {
                        try {
                            $service->deleteTerm($record);
                        } catch (PeriodLockedException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ]);
    }
}
