<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AttendanceSessionResource\Pages;

use App\Filament\Admin\Concerns\InteractsWithCampusScope;
use App\Filament\Admin\Resources\AttendanceSessionResource;
use App\Modules\Student\Models\Tenant\StudentEnrollment;
use App\Modules\TimetableAttendance\Actions\MarkAttendanceAction;
use App\Modules\TimetableAttendance\Actions\RequestPostLockAttendanceEditAction;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Throwable;

class ViewAttendanceSession extends ViewRecord
{
    use InteractsWithCampusScope;

    protected static string $resource = AttendanceSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('finalizeSession')
                ->label('Finalize Register')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(function (): bool {
                    $record = $this->getRecord();

                    return $record instanceof AttendanceSession
                        && !$record->is_finalized
                        && (static::currentTenantUser()?->can('attendance.lock') ?? false);
                })
                ->action(function (MarkAttendanceAction $markAction): void {
                    $record = $this->getRecord();
                    $actor = static::currentTenantUser();
                    if (!$record instanceof AttendanceSession || $actor === null) {
                        return;
                    }

                    try {
                        $markAction->finalizeSession(
                            attendanceSession: $record,
                            actorUserId: (int) $actor->id,
                            actorRole: $actor->getRoleNames()->first(),
                        );

                        Notification::make()->title('Attendance session finalized cleanly.')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('requestPostLockEdit')
                ->label('Request Post-Lock Edit (Maker-Checker)')
                ->icon('heroicon-o-pencil-square')
                ->color('info')
                ->visible(fn (): bool => static::currentTenantUser()?->can('attendance.mark') ?? false)
                ->schema([
                    Select::make('student_enrollment_id')
                        ->label('Student')
                        ->options(function (): array {
                            $record = $this->getRecord();
                            if (!$record instanceof AttendanceSession) {
                                return [];
                            }

                            return StudentEnrollment::query()
                                ->with('student:id,full_name')
                                ->where('section_id', $record->section_id)
                                ->where('academic_session_id', $record->academic_session_id)
                                ->where('enrollment_status', 'active')
                                ->get()
                                ->mapWithKeys(fn (StudentEnrollment $enr): array => [
                                    $enr->id => ($enr->roll_number !== null ? "[{$enr->roll_number}] " : '').$enr->student->full_name,
                                ])
                                ->all();
                        })
                        ->searchable()
                        ->required(),
                    Select::make('proposed_status')
                        ->options([
                            'present' => 'Present',
                            'absent' => 'Absent',
                            'late' => 'Late',
                            'half_day' => 'Half Day',
                            'excused' => 'Excused',
                        ])
                        ->required(),
                    Textarea::make('maker_reason')->label('Correction Justification')->required(),
                    Textarea::make('remarks')->label('Updated Remarks')->nullable(),
                ])
                ->action(function (array $data, RequestPostLockAttendanceEditAction $editAction): void {
                    $record = $this->getRecord();
                    $actor = static::currentTenantUser();
                    if (!$record instanceof AttendanceSession || $actor === null) {
                        return;
                    }

                    try {
                        $approvalId = $editAction->execute(
                            attendanceSession: $record,
                            studentEnrollmentId: (int) $data['student_enrollment_id'],
                            proposedStatus: (string) $data['proposed_status'],
                            makerReason: (string) $data['maker_reason'],
                            makerUserId: (int) $actor->id,
                            remarks: isset($data['remarks']) ? (string) $data['remarks'] : null,
                        );

                        Notification::make()
                            ->title("Maker-Checker post-lock correction request #{$approvalId} submitted.")
                            ->info()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
