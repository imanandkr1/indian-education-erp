<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\RelationManagers;

use App\Filament\Admin\Concerns\InteractsWithPiiReveal;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Models\Tenant\Guardian;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Services\StudentQueryService;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class GuardiansRelationManager extends RelationManager
{
    use InteractsWithPiiReveal;

    protected static string $relationship = 'guardians';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('full_name')->required()->maxLength(160),
            TextInput::make('primary_phone')->required()->maxLength(20),
            TextInput::make('email')->email()->maxLength(160)->nullable(),
            TextInput::make('occupation')->maxLength(100)->nullable(),
            TextInput::make('address_line')->maxLength(255)->nullable(),
            Select::make('relationship')
                ->options([
                    'father' => 'Father',
                    'mother' => 'Mother',
                    'legal_guardian' => 'Legal Guardian',
                    'other' => 'Other',
                ])
                ->default('father')
                ->required(),
            Toggle::make('is_primary_payer')->default(true),
            Toggle::make('is_emergency_contact')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')->searchable(),
                TextColumn::make('pivot.relationship')->label('Relationship')->badge(),
                TextColumn::make('primary_phone')
                    ->label('Phone (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('guardian_contact', $state)),
                TextColumn::make('email')
                    ->label('Email (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('email', $state)),
                IconColumn::make('pivot.is_primary_payer')->label('Primary Payer')->boolean(),
                IconColumn::make('pivot.is_emergency_contact')->label('Emergency')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Link / Add Guardian')
                    ->using(function (array $data, StudentQueryService $queryService): Guardian {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();

                        try {
                            return $queryService->linkOrCreateGuardian(
                                student: $student,
                                guardianAttributes: $data,
                                relationship: (string) ($data['relationship'] ?? 'father'),
                                isPrimaryPayer: (bool) ($data['is_primary_payer'] ?? true),
                                isEmergencyContact: (bool) ($data['is_emergency_contact'] ?? true),
                            );
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ])
            ->recordActions([
                static::piiRevealAction(
                    name: 'revealGuardianPhone',
                    label: 'View Full Contact',
                    fieldName: 'guardian_contact',
                    displayLabel: 'Guardian Phone',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Guardian ? $record->primary_phone : null,
                ),
            ]);
    }
}
