<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Actions\DispatchStudentImportBatchAction;
use App\Modules\Student\Actions\RunStudentImportDryRunAction;
use App\Modules\Student\Models\Tenant\StudentImportBatch;
use App\Modules\Student\Models\Tenant\StudentImportRowError;
use App\Modules\Student\Services\StudentImportService;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

class StudentImportPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = 'Admissions & Students';

    protected static ?string $navigationLabel = 'Bulk Student Import';

    protected static ?int $navigationSort = 27;

    protected string $view = 'filament.admin.pages.student-import';

    public ?int $campus_id = null;

    public ?int $academic_session_id = null;

    public mixed $upload = null;

    public ?int $activeBatchId = null;

    public static function canAccess(): bool
    {
        $user = auth('web')->user();

        return $user instanceof User && $user->hasPermissionTo('students.import');
    }

    public function mount(ActiveCampusContext $campusContext): void
    {
        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;

        $this->campus_id = $campusContext->getActiveCampusId($tenantUser)
            ?? $campusContext->accessibleCampuses($tenantUser)->first()?->id;
        $this->academic_session_id = AcademicSession::query()->where('is_current', true)->value('id');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('campus_id')
                ->label('Target Campus')
                ->options(static function (ActiveCampusContext $campusContext): array {
                    $user = auth('web')->user();

                    return $campusContext->accessibleCampuses($user instanceof User ? $user : null)
                        ->pluck('name', 'id')
                        ->all();
                })
                ->required(),
            Select::make('academic_session_id')
                ->label('Target Academic Session')
                ->options(fn (): array => AcademicSession::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->required(),
            FileUpload::make('upload')
                ->label('Student Roster Spreadsheet (.xlsx or .csv; max 15 MB; Zero raw Aadhaar)')
                ->storeFiles(false)
                ->acceptedFileTypes([
                    'text/csv',
                    'application/csv',
                    'text/plain',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->maxSize(15360)
                ->required(),
        ]);
    }

    public function runDryRun(
        StudentImportService $importService,
        RunStudentImportDryRunAction $dryRunAction,
    ): void {
        $actor = auth('web')->user();
        if (!$actor instanceof User) {
            return;
        }

        $file = $this->upload;
        if (is_array($file)) {
            $file = reset($file);
        }

        if (!$file instanceof TemporaryUploadedFile || $this->campus_id === null || $this->academic_session_id === null) {
            Notification::make()->title('Select campus, session, and a valid CSV/XLSX file first.')->danger()->send();

            return;
        }

        try {
            $batch = $importService->createBatchFromUpload(
                campusId: (int) $this->campus_id,
                academicSessionId: (int) $this->academic_session_id,
                actorUserId: (int) $actor->id,
                originalFilename: $file->getClientOriginalName(),
                contents: (string) $file->get(),
            );

            $evaluated = $dryRunAction->execute(
                batch: $batch,
                actorUserId: (int) $actor->id,
                actorRole: $actor->getRoleNames()->first(),
            );

            $this->activeBatchId = (int) $evaluated->id;

            Notification::make()
                ->title($evaluated->error_rows === 0
                    ? "Dry-run passed ({$evaluated->valid_rows} valid rows). Ready to dispatch commit batch."
                    : "Dry-run found {$evaluated->error_rows} error(s) out of {$evaluated->total_rows} rows.")
                ->status($evaluated->error_rows === 0 ? 'success' : 'warning')
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function dispatchBatch(DispatchStudentImportBatchAction $dispatchAction): void
    {
        $actor = auth('web')->user();
        if (!$actor instanceof User || $this->activeBatchId === null) {
            return;
        }

        /** @var StudentImportBatch|null $batch */
        $batch = StudentImportBatch::query()->find($this->activeBatchId);
        if (!$batch instanceof StudentImportBatch) {
            return;
        }

        try {
            $busBatch = $dispatchAction->execute(
                batch: $batch,
                actorUserId: (int) $actor->id,
                actorRole: $actor->getRoleNames()->first(),
            );

            Notification::make()
                ->title("Queued Bus::batch [{$busBatch->id}] cleanly for tenant import.")
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function downloadErrorCsv(int $batchId): ?StreamedResponse
    {
        /** @var StudentImportBatch|null $batch */
        $batch = StudentImportBatch::query()->find($batchId);
        if (!$batch instanceof StudentImportBatch || $batch->error_report_s3_path === null) {
            return null;
        }

        return response()->streamDownload(
            static function () use ($batch): void {
                echo (string) Storage::disk('tenant_s3')->get((string) $batch->error_report_s3_path);
            },
            "import-errors-batch-{$batch->id}.csv",
            ['Content-Type' => 'text/csv'],
        );
    }

    #[Computed]
    public function activeBatch(): ?StudentImportBatch
    {
        if ($this->activeBatchId === null) {
            return null;
        }

        return StudentImportBatch::query()->find($this->activeBatchId);
    }

    /**
     * @return Collection<int, StudentImportRowError>
     */
    #[Computed]
    public function activeErrors(): Collection
    {
        if ($this->activeBatchId === null) {
            return collect();
        }

        return StudentImportRowError::query()
            ->where('student_import_batch_id', $this->activeBatchId)
            ->orderBy('row_number')
            ->limit(100)
            ->get();
    }

    /**
     * @return Collection<int, StudentImportBatch>
     */
    #[Computed]
    public function recentBatches(): Collection
    {
        $user = auth('web')->user();
        $campusId = app(ActiveCampusContext::class)->getActiveCampusId($user instanceof User ? $user : null);

        return StudentImportBatch::query()
            ->with(['campus', 'academicSession'])
            ->when($campusId !== null, fn ($q) => $q->where('campus_id', $campusId))
            ->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}
