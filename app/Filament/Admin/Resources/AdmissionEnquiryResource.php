<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\AdmissionEnquiryResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Models\Tenant\AdmissionEnquiry;
use App\Modules\Student\Services\AdmissionsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class AdmissionEnquiryResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = AdmissionEnquiry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 21;

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return static::applyActiveCampusScope(parent::getEloquentQuery(), 'campus_id');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            static::accessibleCampusSelect('campus_id', 'Campus', required: true),
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->required(),
            Select::make('target_academic_unit_id')
                ->label('Target Class / Programme')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            TextInput::make('student_name')->required()->maxLength(160),
            TextInput::make('guardian_name')->required()->maxLength(160),
            TextInput::make('guardian_phone')->required()->maxLength(20),
            TextInput::make('guardian_email')->email()->maxLength(160)->nullable(),
            Select::make('status')
                ->options([
                    'new' => 'New',
                    'follow_up' => 'Follow Up',
                    'converted' => 'Converted',
                    'closed' => 'Closed',
                ])
                ->default('new')
                ->required(),
            Textarea::make('notes')->nullable()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('academicSession.session_code')->label('Session'),
                TextColumn::make('targetAcademicUnit.name')->label('Target Class'),
                TextColumn::make('student_name')->searchable()->sortable(),
                TextColumn::make('guardian_name')->searchable(),
                TextColumn::make('guardian_phone')
                    ->label('Guardian Phone (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('guardian_contact', $state)),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'new' => 'New',
                        'follow_up' => 'Follow Up',
                        'converted' => 'Converted',
                        'closed' => 'Closed',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('convertToApplication')
                    ->label('Convert to Application')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->color('primary')
                    ->visible(fn (AdmissionEnquiry $record): bool => in_array($record->status, ['new', 'follow_up'], true)
                        && (static::currentTenantUser()?->can('update', $record) ?? false))
                    ->schema([
                        DatePicker::make('date_of_birth')->label('Date of Birth')->required()->native(false),
                        Select::make('gender')
                            ->options([
                                'male' => 'Male',
                                'female' => 'Female',
                                'other' => 'Other',
                            ])
                            ->default('male')
                            ->required(),
                        Select::make('relationship')
                            ->options([
                                'father' => 'Father',
                                'mother' => 'Mother',
                                'legal_guardian' => 'Legal Guardian',
                                'other' => 'Other',
                            ])
                            ->default('father')
                            ->required(),
                    ])
                    ->action(function (AdmissionEnquiry $record, array $data, AdmissionsService $admissionsService): void {
                        try {
                            $application = $admissionsService->convertEnquiryToApplication($record, $data);
                            Notification::make()
                                ->title("Application [{$application->application_number}] created")
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdmissionEnquiries::route('/'),
            'create' => Pages\CreateAdmissionEnquiry::route('/create'),
            'edit' => Pages\EditAdmissionEnquiry::route('/{record}/edit'),
        ];
    }
}
