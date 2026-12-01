<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AcademicPeriodLockResource\Pages;

use App\Filament\Admin\Resources\AcademicPeriodLockResource;
use App\Modules\Academic\Actions\LockAcademicPeriodAction;
use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\Term;
use App\Modules\IAM\Models\Tenant\User;
use App\Support\Tenancy\ActiveCampusContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;
use Throwable;

class ListAcademicPeriodLocks extends ListRecords
{
    protected static string $resource = AcademicPeriodLockResource::class;

    #[On('campus-switched')]
    public function refreshOnCampusSwitch(): void
    {
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lockPeriod')
                ->label('Lock Academic Period')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->visible(fn (): bool => auth('web')->user()?->can('create', AcademicPeriodLock::class) ?? false)
                ->schema([
                    Select::make('academic_session_id')
                        ->label('Academic Session')
                        ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                        ->default(fn (): ?int => AcademicSession::query()->where('is_current', true)->value('id'))
                        ->required(),
                    Select::make('term_id')
                        ->label('Term (Optional — Blank Locks Entire Session)')
                        ->options(fn (): array => Term::query()
                            ->with('academicSession')
                            ->orderBy('academic_session_id')
                            ->orderBy('display_order')
                            ->get()
                            ->mapWithKeys(static fn (Term $t): array => [$t->id => "{$t->academicSession->session_code} — {$t->name}"])
                            ->all())
                        ->nullable(),
                    Select::make('campus_id')
                        ->label('Campus (Optional — Blank Locks All Campuses)')
                        ->options(function (ActiveCampusContext $campusContext): array {
                            $user = auth('web')->user();
                            $tenantUser = $user instanceof User ? $user : null;

                            return $campusContext->accessibleCampuses($tenantUser)->pluck('name', 'id')->all();
                        })
                        ->default(function (ActiveCampusContext $campusContext): ?int {
                            $user = auth('web')->user();
                            $tenantUser = $user instanceof User ? $user : null;

                            return $campusContext->getActiveCampusId($tenantUser);
                        })
                        ->nullable()
                        ->placeholder('All Campuses (Institution-Wide)'),
                    Select::make('lock_scope')
                        ->options([
                            AcademicPeriodLock::SCOPE_ATTENDANCE => 'Attendance Only',
                            AcademicPeriodLock::SCOPE_MARKS => 'Marks Only',
                            AcademicPeriodLock::SCOPE_SESSION_ALL => 'Full Session / Academic Structure',
                        ])
                        ->required(),
                ])
                ->action(function (array $data, LockAcademicPeriodAction $lockAction): void {
                    try {
                        /** @var User $actor */
                        $actor = auth('web')->user();
                        $lockAction->execute(
                            sessionId: (int) $data['academic_session_id'],
                            lockScope: (string) $data['lock_scope'],
                            actorUserId: (int) $actor->id,
                            actorRole: $actor->getRoleNames()->first(),
                            campusId: isset($data['campus_id']) ? (int) $data['campus_id'] : null,
                            termId: isset($data['term_id']) ? (int) $data['term_id'] : null,
                        );
                        Notification::make()->title('Academic period locked and audited')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
