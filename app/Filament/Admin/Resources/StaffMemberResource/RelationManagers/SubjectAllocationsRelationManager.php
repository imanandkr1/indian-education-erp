<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffMemberResource\RelationManagers;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Modules\Staff\Models\Tenant\StaffSubjectAllocation;
use App\Modules\Staff\Services\StaffAllocationService;
use App\Support\Tenancy\ActiveCampusContext;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

class SubjectAllocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjectAllocations';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('campus_id')
                ->label('Campus')
                ->options(function (ActiveCampusContext $campusContext): array {
                    $user = auth('web')->user();

                    return $campusContext->accessibleCampuses($user instanceof User ? $user : null)->pluck('name', 'id')->all();
                })
                ->default(function (): ?int {
                    $owner = $this->getOwnerRecord();

                    return $owner instanceof StaffMember ? (int) $owner->primary_campus_id : null;
                })
                ->required(),
            Select::make('academic_session_id')
                ->label('Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                ->required(),
            Select::make('section_id')
                ->label('Section')
                ->options(fn (): array => Section::query()->with('academicUnit')->get()->mapWithKeys(fn (Section $s): array => [$s->id => "{$s->academicUnit?->name} - {$s->name}"])->all())
                ->searchable()
                ->required(),
            Select::make('subject_id')
                ->label('Subject')
                ->options(fn (): array => Subject::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            Toggle::make('is_class_teacher')->label('Designate as Class Teacher')->default(false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('campus.code')->label('Campus')->badge(),
                TextColumn::make('academicSession.session_code')->label('Session'),
                TextColumn::make('section.academicUnit.name')->label('Class / Unit'),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('subject.name')->label('Subject'),
                IconColumn::make('is_class_teacher')->label('Class Teacher')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->using(function (array $data, StaffAllocationService $service): StaffSubjectAllocation {
                        /** @var StaffMember $staff */
                        $staff = $this->getOwnerRecord();
                        $actor = auth('web')->user();
                        $tenantUser = $actor instanceof User ? $actor : null;

                        try {
                            return $service->assignSubjectAndOptionalClassTeacher(
                                campusId: (int) $data['campus_id'],
                                academicSessionId: (int) $data['academic_session_id'],
                                staffMemberId: (int) $staff->id,
                                sectionId: (int) $data['section_id'],
                                subjectId: (int) $data['subject_id'],
                                isClassTeacher: (bool) ($data['is_class_teacher'] ?? false),
                                actorUserId: $tenantUser?->id,
                                actorRole: $tenantUser?->getRoleNames()->first(),
                            );
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            throw $e;
                        }
                    }),
            ]);
    }
}
