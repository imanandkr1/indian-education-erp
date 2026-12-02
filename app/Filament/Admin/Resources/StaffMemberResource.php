<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Concerns\InteractsWithPiiReveal;
use App\Filament\Admin\Resources\StaffMemberResource\Pages;
use App\Filament\Admin\Resources\StaffMemberResource\RelationManagers\QualificationsRelationManager;
use App\Filament\Admin\Resources\StaffMemberResource\RelationManagers\SubjectAllocationsRelationManager;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Staff\Models\Tenant\StaffDepartment;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Support\Security\BlindIndexService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StaffMemberResource extends Resource
{
    use InteractsWithCampusScope;
    use InteractsWithPiiReveal;

    protected static ?string $model = StaffMember::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|UnitEnum|null $navigationGroup = 'Staff & Faculty';

    protected static ?int $navigationSort = 37;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'primary_campus_id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            static::accessibleCampusSelect('primary_campus_id', 'Primary Campus', required: true),
            Select::make('staff_department_id')
                ->label('Department')
                ->options(fn (): array => StaffDepartment::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->nullable(),
            Select::make('user_id')
                ->label('Linked User Account')
                ->options(fn (): array => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->nullable(),
            TextInput::make('staff_code')->required()->maxLength(32)->unique(ignoreRecord: true),
            TextInput::make('full_name')->required()->maxLength(160),
            TextInput::make('designation')->required()->maxLength(100),
            Select::make('staff_category')
                ->options([
                    'teaching' => 'Teaching',
                    'non_teaching' => 'Non-Teaching',
                ])
                ->default('teaching')
                ->required(),
            DatePicker::make('joining_on')->required()->native(false),
            Select::make('status')
                ->options([
                    'active' => 'Active',
                    'on_leave' => 'On Leave',
                    'resigned' => 'Resigned',
                    'terminated' => 'Terminated',
                ])
                ->default('active')
                ->required(),
            TextInput::make('phone')->maxLength(20)->nullable(),
            TextInput::make('email')->email()->maxLength(160)->nullable(),
            Section::make('Encrypted Financial & Tax Profile (PII Protected)')
                ->visible(static function (string $operation): bool {
                    if ($operation === 'create') {
                        return true;
                    }

                    $actor = static::currentTenantUser();

                    return $actor !== null && app(PiiRevealService::class)->canReveal($actor, 'salary');
                })
                ->columns(2)
                ->schema([
                    TextInput::make('pan_number')
                        ->label('PAN Number (leave blank on edit to preserve existing)')
                        ->maxLength(16)
                        ->formatStateUsing(static fn (?string $state, string $operation): ?string => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (?string $state): bool => filled($state))
                        ->nullable(),
                    TextInput::make('bank_account_number')
                        ->label('Bank Account Number (leave blank on edit to preserve existing)')
                        ->maxLength(32)
                        ->formatStateUsing(static fn (?string $state, string $operation): ?string => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (?string $state): bool => filled($state))
                        ->nullable(),
                    TextInput::make('ifsc_code')
                        ->label('IFSC Code (leave blank on edit to preserve existing)')
                        ->maxLength(16)
                        ->formatStateUsing(static fn (?string $state, string $operation): ?string => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (?string $state): bool => filled($state))
                        ->nullable(),
                    TextInput::make('encrypted_base_salary_paisa')
                        ->label('Base Salary (Paisa — BIGINT integer)')
                        ->numeric()
                        ->minValue(0)
                        ->formatStateUsing(static fn (mixed $state, string $operation): mixed => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (mixed $state): bool => filled($state))
                        ->nullable(),
                    TextInput::make('encrypted_allowances_paisa')
                        ->label('Allowances (Paisa — BIGINT integer)')
                        ->numeric()
                        ->minValue(0)
                        ->formatStateUsing(static fn (mixed $state, string $operation): mixed => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (mixed $state): bool => filled($state))
                        ->nullable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('staff_code')->badge()->searchable()->sortable(),
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('primaryCampus.code')->label('Campus')->badge(),
                TextColumn::make('department.name')->label('Department')->placeholder('—'),
                TextColumn::make('designation')->searchable(),
                TextColumn::make('staff_category')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('pan_number')
                    ->label('PAN (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('pan_number', $state)),
                TextColumn::make('bank_account_number')
                    ->label('Bank A/C (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('bank_account_number', $state)),
                TextColumn::make('encrypted_gross_salary_paisa')
                    ->label('Gross Salary (Masked)')
                    ->formatStateUsing(fn (?int $state): string => app(PiiRevealService::class)->maskValue('salary', $state !== null ? (string) $state : null)),
            ])
            ->filters([
                SelectFilter::make('staff_category')
                    ->options([
                        'teaching' => 'Teaching',
                        'non_teaching' => 'Non-Teaching',
                    ]),
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'on_leave' => 'On Leave',
                        'resigned' => 'Resigned',
                        'terminated' => 'Terminated',
                    ]),
                Filter::make('pan_exact')
                    ->label('Exact PAN Search (Blind Index)')
                    ->form([
                        TextInput::make('pan_number')->label('PAN Number')->maxLength(16),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $pan = trim((string) ($data['pan_number'] ?? ''));
                        if ($pan === '') {
                            return $query;
                        }

                        $hash = app(BlindIndexService::class)->generateHex(strtoupper($pan));

                        return $query->where('pan_number_hash', $hash);
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                static::piiRevealAction(
                    name: 'revealPan',
                    label: 'View PAN',
                    fieldName: 'pan_number',
                    displayLabel: 'PAN Number',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof StaffMember ? $record->pan_number : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof StaffMember ? (int) $record->primary_campus_id : null,
                ),
                static::piiRevealAction(
                    name: 'revealBankAccount',
                    label: 'View Bank A/C',
                    fieldName: 'bank_account_number',
                    displayLabel: 'Bank Account',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof StaffMember
                        ? trim(($record->bank_account_number ?? '').($record->ifsc_code ? " (IFSC: {$record->ifsc_code})" : ''))
                        : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof StaffMember ? (int) $record->primary_campus_id : null,
                ),
                static::piiRevealAction(
                    name: 'revealSalary',
                    label: 'View Salary',
                    fieldName: 'salary',
                    displayLabel: 'Gross Salary (Paisa)',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof StaffMember && $record->encrypted_gross_salary_paisa !== null
                        ? "{$record->encrypted_gross_salary_paisa} paisa (Base: ".($record->encrypted_base_salary_paisa ?? 0).', Allowances: '.($record->encrypted_allowances_paisa ?? 0).')'
                        : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof StaffMember ? (int) $record->primary_campus_id : null,
                ),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            QualificationsRelationManager::class,
            SubjectAllocationsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaffMembers::route('/'),
            'create' => Pages\CreateStaffMember::route('/create'),
            'edit' => Pages\EditStaffMember::route('/{record}/edit'),
        ];
    }
}
