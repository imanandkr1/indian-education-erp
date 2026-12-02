<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Actions\ExecuteSessionRolloverAction;
use App\Modules\Student\Models\Tenant\SessionRolloverBatch;
use App\Modules\Student\Services\SessionRolloverService;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Throwable;
use UnitEnum;

class SessionRolloverPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?string $navigationLabel = 'Session Rollover';

    protected static ?int $navigationSort = 28;

    protected string $view = 'filament.admin.pages.session-rollover';

    public ?int $source_session_id = null;

    public ?int $target_session_id = null;

    public ?int $campus_id = null;

    /**
     * @var array{eligible_total: int, would_promote: int, would_graduate: int, would_skip: int}|null
     */
    public ?array $previewSummary = null;

    public ?int $lastRolloverBatchId = null;

    public static function canAccess(): bool
    {
        $user = auth('web')->user();

        return $user instanceof User && $user->hasPermissionTo('rollover.execute');
    }

    public function mount(ActiveCampusContext $campusContext): void
    {
        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;

        $this->source_session_id = AcademicSession::query()->where('is_current', true)->value('id');
        $this->campus_id = $campusContext->getActiveCampusId($tenantUser)
            ?? (!$campusContext->isMultiCampusScope($tenantUser)
                ? $campusContext->accessibleCampuses($tenantUser)->first()?->id
                : null);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('source_session_id')
                ->label('Source Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->required(),
            Select::make('target_session_id')
                ->label('Target Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->required(),
            Select::make('campus_id')
                ->label('Campus Scope')
                ->options(static function (ActiveCampusContext $campusContext): array {
                    $user = auth('web')->user();

                    return $campusContext->accessibleCampuses($user instanceof User ? $user : null)
                        ->pluck('name', 'id')
                        ->all();
                })
                ->default(static function (ActiveCampusContext $campusContext): ?int {
                    $user = auth('web')->user();

                    return $campusContext->getActiveCampusId($user instanceof User ? $user : null);
                })
                ->placeholder(static function (ActiveCampusContext $campusContext): string {
                    $user = auth('web')->user();

                    return $campusContext->isMultiCampusScope($user instanceof User ? $user : null)
                        ? 'All Campuses'
                        : 'Select accessible campus';
                })
                ->required(static function (ActiveCampusContext $campusContext): bool {
                    $user = auth('web')->user();

                    return !$campusContext->isMultiCampusScope($user instanceof User ? $user : null);
                }),
        ]);
    }

    public function previewRollover(SessionRolloverService $rolloverService): void
    {
        if ($this->source_session_id === null || $this->target_session_id === null) {
            Notification::make()->title('Select both source and target academic sessions.')->danger()->send();

            return;
        }

        try {
            $this->previewSummary = $rolloverService->preview(
                sourceSessionId: (int) $this->source_session_id,
                targetSessionId: (int) $this->target_session_id,
                campusId: $this->campus_id !== null ? (int) $this->campus_id : null,
            );

            Notification::make()->title('Rollover preview computed cleanly.')->info()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function executeRollover(ExecuteSessionRolloverAction $rolloverAction): void
    {
        $actor = auth('web')->user();
        if (!$actor instanceof User || $this->source_session_id === null || $this->target_session_id === null) {
            return;
        }

        try {
            $batch = $rolloverAction->execute(
                sourceSessionId: (int) $this->source_session_id,
                targetSessionId: (int) $this->target_session_id,
                actorUserId: (int) $actor->id,
                actorRole: $actor->getRoleNames()->first(),
                campusId: $this->campus_id !== null ? (int) $this->campus_id : null,
            );

            $this->lastRolloverBatchId = (int) $batch->id;

            Notification::make()
                ->title("Rollover Batch #{$batch->id} completed: {$batch->promoted_count} promoted, {$batch->detained_count} detained, {$batch->alumni_count} alumni.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /**
     * @return Collection<int, SessionRolloverBatch>
     */
    #[Computed]
    public function recentRollovers(): Collection
    {
        $user = auth('web')->user();
        $campusId = app(ActiveCampusContext::class)->getActiveCampusId($user instanceof User ? $user : null);

        return SessionRolloverBatch::query()
            ->with(['sourceSession', 'targetSession', 'campus'])
            ->when($campusId !== null, fn ($q) => $q->where('campus_id', $campusId))
            ->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}
