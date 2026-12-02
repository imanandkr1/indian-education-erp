<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AttendanceSessionResource\Pages;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\AttendanceSessionResource;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\Student\Services\StudentQueryService;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ListAttendanceSessions extends ListRecords
{
    use InteractsWithCampusScope;

    protected static string $resource = AttendanceSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('takeRegister')
                ->label('Take / Update Student Register')
                ->icon('heroicon-o-clipboard-document-check')
                ->visible(fn (): bool => static::currentTenantUser()?->can('attendance.mark') ?? false)
                ->schema([
                    static::accessibleCampusSelect('campus_id', 'Campus', required: true)->live(),
                    DatePicker::make('attendance_date')
                        ->label('Attendance Date')
                        ->default(now()->toDateString())
                        ->native(false)
                        ->live()
                        ->required(),
                    Select::make('section_id')
                        ->label('Class & Section')
                        ->options(function (Get $get): array {
                            $currentSessionId = AcademicSession::query()->where('is_current', true)->value('id');

                            return Section::query()
                                ->with('academicUnit')
                                ->when($get('campus_id'), fn (Builder $q, $campusId): Builder => $q->where('campus_id', (int) $campusId))
                                ->when($currentSessionId, fn (Builder $q, $sessionId): Builder => $q->where('academic_session_id', (int) $sessionId))
                                ->where('is_active', true)
                                ->get()
                                ->mapWithKeys(fn (Section $s): array => [
                                    $s->id => $s->academicUnit->name.' - '.$s->name,
                                ])
                                ->all();
                        })
                        ->searchable()
                        ->live()
                        ->required(),
                    Select::make('attendance_mode')
                        ->options([
                            'daily' => 'Daily Attendance',
                            'period' => 'Period-Wise Attendance',
                        ])
                        ->default('daily')
                        ->live()
                        ->required(),
                    Select::make('timetable_slot_id')
                        ->label('Timetable Slot (Matching Day)')
                        ->visible(fn (Get $get): bool => $get('attendance_mode') === 'period')
                        ->required(fn (Get $get): bool => $get('attendance_mode') === 'period')
                        ->options(function (Get $get): array {
                            $sectionId = $get('section_id');
                            $date = $get('attendance_date');
                            if (!$sectionId || !$date) {
                                return [];
                            }

                            $dayIso = CarbonImmutable::parse((string) $date)->dayOfWeekIso;

                            return TimetableSlot::query()
                                ->with('subject')
                                ->where('section_id', (int) $sectionId)
                                ->where('day_of_week', $dayIso)
                                ->orderBy('period_number')
                                ->get()
                                ->mapWithKeys(fn (TimetableSlot $slot): array => [
                                    $slot->id => "P{$slot->period_number} ({$slot->starts_at}-{$slot->ends_at}) — ".$slot->subject->name,
                                ])
                                ->all();
                        }),
                    Select::make('absent_enrollment_ids')
                        ->label('Mark Absent Students (unselected students will be marked Present)')
                        ->multiple()
                        ->searchable()
                        ->options(function (Get $get): array {
                            $sectionId = $get('section_id');
                            if (!$sectionId) {
                                return [];
                            }

                            $currentSessionId = AcademicSession::query()->where('is_current', true)->value('id');
                            if (!$currentSessionId) {
                                return [];
                            }

                            return StudentEnrollment::query()
                                ->with('student:id,full_name')
                                ->where('section_id', (int) $sectionId)
                                ->where('academic_session_id', (int) $currentSessionId)
                                ->where('enrollment_status', 'active')
                                ->get()
                                ->mapWithKeys(fn (StudentEnrollment $enr): array => [
                                    $enr->id => ($enr->roll_number !== null ? "[{$enr->roll_number}] " : '').$enr->student->full_name,
                                ])
                                ->all();
                        }),
                    Toggle::make('finalize_immediately')
                        ->label('Finalize Immediately (Enable Server-Wins)')
                        ->default(false),
                ])
                ->action(function (array $data, MarkAttendanceAction $markAction, StudentQueryService $studentQueryService): void {
                    $actor = static::currentTenantUser();
                    if ($actor === null) {
                        return;
                    }

                    try {
                        /** @var Section $section */
                        $section = Section::query()->findOrFail((int) $data['section_id']);
                        $activeIds = $studentQueryService->validActiveEnrollmentIdsForSection(
                            (int) $section->id,
                            (int) $section->academic_session_id,
                        );

                        /** @var list<int> $absentIds */
                        $absentIds = array_map('intval', (array) ($data['absent_enrollment_ids'] ?? []));
                        $absentMap = array_flip($absentIds);

                        $records = [];
                        foreach ($activeIds as $enrollmentId) {
                            $records[] = [
                                'student_enrollment_id' => $enrollmentId,
                                'status' => isset($absentMap[$enrollmentId]) ? 'absent' : 'present',
                            ];
                        }

                        if ($records === []) {
                            Notification::make()->title('No active student enrollments found in the selected section.')->warning()->send();

                            return;
                        }

                        $session = $markAction->markStudentRegister(
                            campusId: (int) $data['campus_id'],
                            sectionId: (int) $section->id,
                            attendanceDate: (string) $data['attendance_date'],
                            attendanceMode: (string) $data['attendance_mode'],
                            timetableSlotId: ($data['attendance_mode'] ?? 'daily') === 'period' ? (int) $data['timetable_slot_id'] : null,
                            records: $records,
                            actorUserId: (int) $actor->id,
                            actorRole: $actor->getRoleNames()->first(),
                            finalizeImmediately: (bool) ($data['finalize_immediately'] ?? false),
                        );

                        Notification::make()
                            ->title("Attendance Register #{$session->id} saved ({$records[0]['status']} sample, ".count($records).' students).')
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
