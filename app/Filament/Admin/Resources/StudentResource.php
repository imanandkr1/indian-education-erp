<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Concerns\InteractsWithPiiReveal;
use App\Filament\Admin\Resources\StudentResource\Pages;
use App\Filament\Admin\Resources\StudentResource\RelationManagers\CertificatesRelationManager;
use App\Filament\Admin\Resources\StudentResource\RelationManagers\ConsentsRelationManager;
use App\Filament\Admin\Resources\StudentResource\RelationManagers\DocumentsRelationManager;
use App\Filament\Admin\Resources\StudentResource\RelationManagers\EnrollmentsRelationManager;
use App\Filament\Admin\Resources\StudentResource\RelationManagers\GuardiansRelationManager;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Section as AcademicSection;
use App\Modules\IAM\Services\PiiRevealService;
use App\Modules\Student\Actions\IssueCertificateAction;
use App\Modules\Student\Actions\RequestTransferCertificateAction;
use App\Modules\Student\Models\Tenant\CertificateTemplate;
use App\Modules\Student\Models\Tenant\Student;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\States\TransferredState;
use App\Support\Security\BlindIndexService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class StudentResource extends Resource
{
    use InteractsWithCampusScope;
    use InteractsWithPiiReveal;

    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?int $navigationSort = 23;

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
            Section::make('Student Core Identity')
                ->columns(2)
                ->schema([
                    static::accessibleCampusSelect('primary_campus_id', 'Primary Campus', required: true)->live(),
                    TextInput::make('admission_number')
                        ->label('Admission Number (auto if blank on create)')
                        ->maxLength(40)
                        ->unique(ignoreRecord: true)
                        ->disabled(fn (string $operation): bool => $operation !== 'create'),
                    TextInput::make('sr_number')
                        ->label('SR Number (auto if blank on create)')
                        ->maxLength(40)
                        ->unique(ignoreRecord: true)
                        ->disabled(fn (string $operation): bool => $operation !== 'create'),
                    TextInput::make('full_name')->required()->maxLength(160),
                    DatePicker::make('date_of_birth')->required()->native(false),
                    Select::make('gender')
                        ->options([
                            'male' => 'Male',
                            'female' => 'Female',
                            'other' => 'Other',
                        ])
                        ->required(),
                    DatePicker::make('effective_join_on')->default(now()->toDateString())->required()->native(false),
                    DatePicker::make('effective_leaving_on')->native(false)->visibleOn('edit'),
                ]),
            Section::make('Initial Academic Placement & Guardian')
                ->visibleOn('create')
                ->columns(2)
                ->schema([
                    Select::make('academic_session_id')
                        ->label('Academic Session')
                        ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                        ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                        ->live()
                        ->required(),
                    Select::make('academic_unit_id')
                        ->label('Class / Programme')
                        ->options(fn (): array => AcademicUnit::query()->orderBy('display_order')->pluck('name', 'id')->all())
                        ->live()
                        ->searchable()
                        ->required(),
                    Select::make('section_id')
                        ->label('Section')
                        ->options(function (Get $get): array {
                            return AcademicSection::query()
                                ->when($get('primary_campus_id'), fn (Builder $q, $campusId): Builder => $q->where('campus_id', (int) $campusId))
                                ->when($get('academic_session_id'), fn (Builder $q, $sessionId): Builder => $q->where('academic_session_id', (int) $sessionId))
                                ->when($get('academic_unit_id'), fn (Builder $q, $unitId): Builder => $q->where('academic_unit_id', (int) $unitId))
                                ->where('is_active', true)
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->required(),
                    TextInput::make('roll_number')->maxLength(24)->nullable(),
                    TextInput::make('guardian_name')->label('Primary Guardian Name')->required()->maxLength(160),
                    TextInput::make('guardian_phone')->label('Primary Guardian Phone')->required()->maxLength(20),
                    TextInput::make('guardian_email')->label('Guardian Email')->email()->maxLength(160)->nullable(),
                    Select::make('relationship')
                        ->options([
                            'father' => 'Father',
                            'mother' => 'Mother',
                            'legal_guardian' => 'Legal Guardian',
                            'other' => 'Other',
                        ])
                        ->default('father')
                        ->required(),
                ]),
            Section::make('Statutory & Purpose-Based Optional Demographics (Zero Raw Aadhaar)')
                ->columns(2)
                ->schema([
                    TextInput::make('apaar_id')
                        ->label('APAAR ID (Encrypted + Blind Indexed; leave blank on edit to preserve)')
                        ->maxLength(32)
                        ->formatStateUsing(static fn (?string $state, string $operation): ?string => $operation === 'create' ? $state : null)
                        ->dehydrated(static fn (?string $state): bool => filled($state))
                        ->nullable(),
                    TextInput::make('udise_pen')->label('UDISE PEN')->maxLength(24)->unique(ignoreRecord: true)->nullable(),
                    Select::make('social_category')
                        ->label('Social Category (Optional / Restricted)')
                        ->options([
                            'general' => 'General',
                            'sc' => 'SC',
                            'st' => 'ST',
                            'obc' => 'OBC',
                            'ews' => 'EWS',
                        ])
                        ->nullable(),
                    Toggle::make('bpl_status')->label('BPL Status (Optional / Restricted)')->nullable(),
                    TextInput::make('blood_group')->label('Blood Group (Optional)')->maxLength(5)->nullable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('admission_number')->badge()->searchable()->sortable(),
                TextColumn::make('sr_number')->searchable()->sortable(),
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('primaryCampus.code')->label('Campus')->badge(),
                TextColumn::make('lifecycle_state')
                    ->label('Lifecycle State')
                    ->formatStateUsing(fn (mixed $state): string => (string) $state)
                    ->badge(),
                TextColumn::make('udise_pen')->label('UDISE PEN')->placeholder('—')->searchable(),
                TextColumn::make('apaar_id')
                    ->label('APAAR ID (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('apaar_id', $state)),
                TextColumn::make('blood_group')
                    ->label('Blood Group (Masked)')
                    ->formatStateUsing(fn (?string $state): string => app(PiiRevealService::class)->maskValue('blood_group', $state)),
            ])
            ->filters([
                SelectFilter::make('lifecycle_state')
                    ->options([
                        'admitted' => 'Admitted',
                        'active' => 'Active',
                        'promoted' => 'Promoted',
                        'transferred' => 'Transferred',
                        'alumni' => 'Alumni',
                    ]),
                Filter::make('apaar_exact')
                    ->label('Exact APAAR Search (Blind Index)')
                    ->form([
                        TextInput::make('apaar_id')->label('APAAR ID')->maxLength(32),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $apaar = trim((string) ($data['apaar_id'] ?? ''));
                        if ($apaar === '') {
                            return $query;
                        }

                        return $query->where('apaar_id_hash', app(BlindIndexService::class)->generateHex($apaar));
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::piiRevealAction(
                    name: 'revealApaar',
                    label: 'View APAAR',
                    fieldName: 'apaar_id',
                    displayLabel: 'APAAR ID',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Student ? $record->apaar_id : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof Student ? (int) $record->primary_campus_id : null,
                ),
                static::piiRevealAction(
                    name: 'revealSocialCategory',
                    label: 'View Social Category',
                    fieldName: 'social_category',
                    displayLabel: 'Social Category',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Student && $record->social_category !== null
                        ? strtoupper($record->social_category).' (BPL: '.($record->bpl_status ? 'Yes' : 'No').')'
                        : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof Student ? (int) $record->primary_campus_id : null,
                ),
                static::piiRevealAction(
                    name: 'revealBloodGroup',
                    label: 'View Blood Group',
                    fieldName: 'blood_group',
                    displayLabel: 'Blood Group',
                    rawValueResolver: static fn (Model $record): ?string => $record instanceof Student ? $record->blood_group : null,
                    campusIdResolver: static fn (Model $record): ?int => $record instanceof Student ? (int) $record->primary_campus_id : null,
                ),
                Action::make('issueCertificate')
                    ->label('Issue Certificate')
                    ->icon('heroicon-o-document-check')
                    ->color('info')
                    ->visible(fn (Student $record): bool => (static::currentTenantUser()?->can('certificates.issue') ?? false)
                        && $record->enrollments()->exists())
                    ->schema([
                        Select::make('student_enrollment_id')
                            ->label('Enrollment')
                            ->options(fn (Student $record): array => StudentEnrollment::query()
                                ->where('student_id', $record->id)
                                ->with(['academicSession', 'academicUnit', 'section'])
                                ->get()
                                ->mapWithKeys(fn (StudentEnrollment $e): array => [
                                    $e->id => "{$e->academicSession?->session_code} — {$e->academicUnit?->name} ({$e->section?->name})",
                                ])
                                ->all())
                            ->required(),
                        Select::make('certificate_template_id')
                            ->label('Template (Bonafide / Character / ID Card)')
                            ->options(fn (): array => CertificateTemplate::query()
                                ->where('is_active', true)
                                ->where('certificate_type', '!=', 'tc')
                                ->pluck('name', 'id')
                                ->all())
                            ->required(),
                    ])
                    ->action(function (Student $record, array $data, IssueCertificateAction $issueAction): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            /** @var StudentEnrollment $enrollment */
                            $enrollment = StudentEnrollment::query()->findOrFail((int) $data['student_enrollment_id']);
                            /** @var CertificateTemplate $template */
                            $template = CertificateTemplate::query()->findOrFail((int) $data['certificate_template_id']);

                            $issue = $issueAction->execute(
                                student: $record,
                                enrollment: $enrollment,
                                template: $template,
                                actorUserId: (int) $actor->id,
                                actorRole: $actor->getRoleNames()->first(),
                            );

                            Notification::make()
                                ->title("Certificate [{$issue->serial_number}] issued cleanly.")
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('requestTransferCertificate')
                    ->label('Request TC (Maker-Checker)')
                    ->icon('heroicon-o-arrow-right-on-rectangle')
                    ->color('warning')
                    ->visible(fn (Student $record): bool => (static::currentTenantUser()?->can('certificates.issue') ?? false)
                        && !($record->lifecycle_state instanceof TransferredState)
                        && $record->enrollments()->exists())
                    ->schema([
                        Select::make('student_enrollment_id')
                            ->label('Enrollment')
                            ->options(fn (Student $record): array => StudentEnrollment::query()
                                ->where('student_id', $record->id)
                                ->with(['academicSession', 'academicUnit', 'section'])
                                ->get()
                                ->mapWithKeys(fn (StudentEnrollment $e): array => [
                                    $e->id => "{$e->academicSession?->session_code} — {$e->academicUnit?->name} ({$e->section?->name})",
                                ])
                                ->all())
                            ->required(),
                        Select::make('certificate_template_id')
                            ->label('TC Template')
                            ->options(fn (): array => CertificateTemplate::query()
                                ->where('is_active', true)
                                ->where('certificate_type', 'tc')
                                ->pluck('name', 'id')
                                ->all())
                            ->required(),
                        Textarea::make('leaving_reason')->label('Transfer / Leaving Reason')->required(),
                        DatePicker::make('effective_leaving_on')->default(now()->toDateString())->required()->native(false),
                        Toggle::make('waiver_approved')->label('Principal Fee Dues Waiver Approved')->default(false),
                    ])
                    ->action(function (Student $record, array $data, RequestTransferCertificateAction $tcAction): void {
                        $actor = static::currentTenantUser();
                        if ($actor === null) {
                            return;
                        }

                        try {
                            /** @var StudentEnrollment $enrollment */
                            $enrollment = StudentEnrollment::query()->findOrFail((int) $data['student_enrollment_id']);
                            /** @var CertificateTemplate $template */
                            $template = CertificateTemplate::query()->findOrFail((int) $data['certificate_template_id']);

                            $approvalId = $tcAction->execute(
                                student: $record,
                                enrollment: $enrollment,
                                tcTemplate: $template,
                                makerUserId: (int) $actor->id,
                                leavingReason: (string) $data['leaving_reason'],
                                effectiveLeavingOn: (string) $data['effective_leaving_on'],
                                waiverApproved: (bool) ($data['waiver_approved'] ?? false),
                            );

                            Notification::make()
                                ->title("TC Maker-Checker request #{$approvalId} submitted.")
                                ->info()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            EnrollmentsRelationManager::class,
            GuardiansRelationManager::class,
            DocumentsRelationManager::class,
            CertificatesRelationManager::class,
            ConsentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudents::route('/'),
            'create' => Pages\CreateStudent::route('/create'),
            'view' => Pages\ViewStudent::route('/{record}'),
            'edit' => Pages\EditStudent::route('/{record}/edit'),
        ];
    }
}
