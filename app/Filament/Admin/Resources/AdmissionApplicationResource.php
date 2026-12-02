<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\AdmissionApplicationResource\Pages;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Actions\AdmitStudentAction;
use App\Modules\Student\Models\Tenant\AdmissionApplication;
use App\Modules\Student\Services\AdmissionsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

class AdmissionApplicationResource extends Resource
{
    use InteractsWithCampusScope;

    protected static ?string $model = AdmissionApplication::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 22;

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
            Select::make('academic_unit_id')
                ->label('Class / Programme')
                ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            TextInput::make('application_number')
                ->label('Application Number (auto if empty)')
                ->maxLength(40)
                ->unique(ignoreRecord: true)
                ->nullable(),
            TextInput::make('student_name')->required()->maxLength(160),
            DatePicker::make('date_of_birth')->required()->native(false),
            Select::make('gender')
                ->options([
                    'male' => 'Male',
                    'female' => 'Female',
                    'other' => 'Other',
                ])
                ->required(),
            TextInput::make('guardian_name')->required()->maxLength(160),
            TextInput::make('guardian_phone')->required()->maxLength(20),
            TextInput::make('guardian_email')->email()->maxLength(160)->nullable(),
            Select::make('relationship')
                ->options([
                    'father' => 'Father',
                    'mother' => 'Mother',
                    'legal_guardian' => 'Legal Guardian',
                    'other' => 'Other',
                ])
                ->default('father')
                ->required(),
            Textarea::make('remarks')->nullable()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('application_number')->badge()->searchable()->sortable(),
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('academicSession.session_code')->label('Session'),
                TextColumn::make('academicUnit.name')->label('Class'),
                TextColumn::make('student_name')->searchable()->sortable(),
                TextColumn::make('guardian_phone')
                    ->label('Guardian Phone (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('guardian_contact', $state)),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'submitted' => 'Submitted',
                        'verified' => 'Verified',
                        'approved' => 'Approved (Admitted)',
                        'rejected' => 'Rejected',
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (AdmissionApplication $record): bool => $record->status !== 'approved'),
                Action::make('verifyApplication')
                    ->label('Verify Documents')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->visible(fn (AdmissionApplication $record): bool => in_array($record->status, ['draft', 'submitted'], true)
                        && (static::currentTenantUser()?->can('verify', $record) ?? false))
                    ->schema([
                        Textarea::make('remarks')->label('Verification Remarks')->nullable(),
                    ])
                    ->action(function (AdmissionApplication $record, array $data, AdmissionsService $admissionsService): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $admissionsService->verifyApplication(
                                application: $record,
                                verifierUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                                remarks: isset($data['remarks']) ? (string) $data['remarks'] : null,
                            );

                            Notification::make()->title("Application [{$record->application_number}] verified.")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('confirmAndAdmit')
                    ->label('Confirm & Admit')
                    ->icon('heroicon-o-academic-cap')
                    ->color('success')
                    ->visible(fn (AdmissionApplication $record): bool => in_array($record->status, ['submitted', 'verified'], true)
                        && (static::currentTenantUser()?->can('admit', $record) ?? false))
                    ->schema([
                        Select::make('section_id')
                            ->label('Assign Section')
                            ->options(fn (AdmissionApplication $record): array => Section::query()
                                ->where('campus_id', $record->campus_id)
                                ->where('academic_session_id', $record->academic_session_id)
                                ->where('academic_unit_id', $record->academic_unit_id)
                                ->where('is_active', true)
                                ->pluck('name', 'id')
                                ->all())
                            ->required(),
                        TextInput::make('roll_number')->maxLength(24)->nullable(),
                        TextInput::make('apaar_id')->label('APAAR ID (Encrypted)')->maxLength(32)->nullable(),
                        TextInput::make('udise_pen')->label('UDISE PEN')->maxLength(24)->nullable(),
                        Select::make('social_category')
                            ->label('Social Category (Optional)')
                            ->options([
                                'general' => 'General',
                                'sc' => 'SC',
                                'st' => 'ST',
                                'obc' => 'OBC',
                                'ews' => 'EWS',
                            ])
                            ->nullable(),
                        Toggle::make('bpl_status')->label('BPL Status (Optional)')->nullable(),
                        TextInput::make('blood_group')->label('Blood Group (Optional)')->maxLength(5)->nullable(),
                    ])
                    ->action(function (AdmissionApplication $record, array $data, AdmitStudentAction $admitAction): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            $student = $admitAction->execute(
                                data: $data,
                                actorUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                                application: $record,
                            );

                            Notification::make()
                                ->title("Student [{$student->admission_number}] admitted & enrolled!")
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
            'index' => Pages\ListAdmissionApplications::route('/'),
            'create' => Pages\CreateAdmissionApplication::route('/create'),
            'edit' => Pages\EditAdmissionApplication::route('/{record}/edit'),
        ];
    }
}
