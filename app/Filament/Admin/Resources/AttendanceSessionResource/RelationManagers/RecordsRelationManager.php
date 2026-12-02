<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AttendanceSessionResource\RelationManagers;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\TimetableAttendance\Actions\RequestPostLockAttendanceEditAction;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceRecord;
use App\Modules\TimetableAttendance\Models\Tenant\AttendanceSession;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

class RecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'records';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('studentEnrollment.roll_number')->label('Roll No')->placeholder('—')->sortable(),
                TextColumn::make('studentEnrollment.student.full_name')->label('Student')->searchable()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('remarks')->placeholder('—'),
            ])
            ->recordActions([
                Action::make('requestCorrection')
                    ->label('Request Correction')
                    ->icon('heroicon-o-pencil-square')
                    ->color('info')
                    ->visible(function (): bool {
                        $user = auth('web')->user();

                        return $user instanceof User && $user->can('attendance.mark');
                    })
                    ->schema([
                        Select::make('proposed_status')
                            ->options([
                                'present' => 'Present',
                                'absent' => 'Absent',
                                'late' => 'Late',
                                'half_day' => 'Half Day',
                                'excused' => 'Excused',
                            ])
                            ->required(),
                        Textarea::make('maker_reason')->label('Reason for Post-Lock Edit')->required(),
                        Textarea::make('remarks')->nullable(),
                    ])
                    ->action(function (AttendanceRecord $record, array $data, RequestPostLockAttendanceEditAction $editAction): void {
                        $owner = $this->getOwnerRecord();
                        $actor = auth('web')->user();
                        if (!$owner instanceof AttendanceSession || !$actor instanceof User) {
                            return;
                        }

                        try {
                            $approvalId = $editAction->execute(
                                attendanceSession: $owner,
                                studentEnrollmentId: (int) $record->student_enrollment_id,
                                proposedStatus: (string) $data['proposed_status'],
                                makerReason: (string) $data['maker_reason'],
                                makerUserId: (int) $actor->id,
                                remarks: isset($data['remarks']) ? (string) $data['remarks'] : null,
                            );

                            Notification::make()
                                ->title("Post-lock correction approval request #{$approvalId} submitted.")
                                ->info()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }
}
