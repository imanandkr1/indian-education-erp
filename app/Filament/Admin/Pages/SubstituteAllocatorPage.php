<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Platform\Services\TenantSettingService;
use App\Modules\TimetableAttendance\Actions\AssignSubstituteAction;
use App\Modules\TimetableAttendance\Models\Tenant\SubstitutionAssignment;
use App\Modules\TimetableAttendance\Models\Tenant\TimetableSlot;
use App\Modules\TimetableAttendance\Services\SubstituteAllocatorService;
use App\Support\Tenancy\ActiveCampusContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Throwable;
use UnitEnum;

class SubstituteAllocatorPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-plus';

    protected static string|UnitEnum|null $navigationGroup = 'Timetable & Attendance';

    protected static ?string $navigationLabel = 'Substitute Allocator';

    protected static ?int $navigationSort = 42;

    protected string $view = 'filament.admin.pages.substitute-allocator';

    public ?int $campus_id = null;

    public ?string $substitution_date = null;

    public ?int $timetable_slot_id = null;

    public int $max_daily_substitutions = 2;

    public int $max_weekly_substitutions = 6;

    public string $morning_leave_cutoff = '07:30';

    public int $weight_same_subject = 40;

    public int $weight_same_unit = 20;

    public int $weight_low_daily_load = 25;

    public int $weight_low_weekly_load = 15;

    /**
     * @var list<array{
     *     staff_member_id: int,
     *     staff_code: string,
     *     full_name: string,
     *     designation: string,
     *     same_subject: bool,
     *     same_unit: bool,
     *     daily_load: int,
     *     weekly_load: int,
     *     daily_substitutions: int,
     *     weekly_substitutions: int,
     *     score: int
     * }>
     */
    public array $rankedCandidates = [];

    public ?string $rankingError = null;

    public static function canAccess(): bool
    {
        $user = auth('web')->user();

        return $user instanceof User && $user->hasPermissionTo('substitution.manage');
    }

    public function mount(ActiveCampusContext $campusContext, TenantSettingService $settingService): void
    {
        $user = auth('web')->user();
        $tenantUser = $user instanceof User ? $user : null;

        $this->campus_id = $campusContext->getActiveCampusId($tenantUser)
            ?? $campusContext->accessibleCampuses($tenantUser)->first()?->id;

        $this->substitution_date = now()->toDateString();
        $this->loadRulesForCampus($settingService);
    }

    public function updatedCampusId(): void
    {
        $this->timetable_slot_id = null;
        $this->rankedCandidates = [];
        $this->rankingError = null;
        $this->loadRulesForCampus(app(TenantSettingService::class));
    }

    public function updatedSubstitutionDate(): void
    {
        $this->timetable_slot_id = null;
        $this->rankedCandidates = [];
        $this->rankingError = null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            SchemaSection::make('Select Absent Teacher Slot & Date')
                ->columns(3)
                ->schema([
                    Select::make('campus_id')
                        ->label('Campus')
                        ->options(static function (ActiveCampusContext $campusContext): array {
                            $user = auth('web')->user();

                            return $campusContext->accessibleCampuses($user instanceof User ? $user : null)
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->live()
                        ->required(),
                    DatePicker::make('substitution_date')
                        ->label('Substitution Date')
                        ->native(false)
                        ->live()
                        ->required(),
                    Select::make('timetable_slot_id')
                        ->label('Timetable Slot (Matching Weekday)')
                        ->options(function (Get $get): array {
                            $campusId = $get('campus_id');
                            $date = $get('substitution_date');
                            if (!$campusId || !$date) {
                                return [];
                            }

                            $dayIso = CarbonImmutable::parse((string) $date)->dayOfWeekIso;

                            return TimetableSlot::query()
                                ->with(['section.academicUnit', 'subject', 'staffMember'])
                                ->where('campus_id', (int) $campusId)
                                ->where('day_of_week', $dayIso)
                                ->orderBy('period_number')
                                ->get()
                                ->mapWithKeys(fn (TimetableSlot $slot): array => [
                                    $slot->id => sprintf(
                                        'P%d (%s-%s) | %s %s | %s | Regular: %s',
                                        $slot->period_number,
                                        substr($slot->starts_at, 0, 5),
                                        substr($slot->ends_at, 0, 5),
                                        $slot->section->academicUnit->name,
                                        $slot->section->name,
                                        $slot->subject->name,
                                        $slot->staffMember->full_name
                                    ),
                                ])
                                ->all();
                        })
                        ->searchable()
                        ->required(),
                ]),
            SchemaSection::make('Configurable Allocator Scoring Weights & Caps (Per-Campus TenantSetting)')
                ->collapsible()
                ->collapsed()
                ->columns(4)
                ->schema([
                    TextInput::make('max_daily_substitutions')->numeric()->minValue(1)->maxValue(10),
                    TextInput::make('max_weekly_substitutions')->numeric()->minValue(1)->maxValue(30),
                    TextInput::make('morning_leave_cutoff')->maxLength(5),
                    TextInput::make('weight_same_subject')->numeric()->minValue(0)->maxValue(100),
                    TextInput::make('weight_same_unit')->numeric()->minValue(0)->maxValue(100),
                    TextInput::make('weight_low_daily_load')->numeric()->minValue(0)->maxValue(100),
                    TextInput::make('weight_low_weekly_load')->numeric()->minValue(0)->maxValue(100),
                ]),
        ]);
    }

    public function loadCandidates(SubstituteAllocatorService $allocatorService): void
    {
        $this->rankingError = null;

        if ($this->timetable_slot_id === null || $this->substitution_date === null) {
            Notification::make()->title('Select campus, date, and a matching timetable slot.')->warning()->send();

            return;
        }

        try {
            /** @var TimetableSlot $slot */
            $slot = TimetableSlot::query()->findOrFail((int) $this->timetable_slot_id);
            $this->rankedCandidates = $allocatorService->rankCandidates($slot, $this->substitution_date);

            Notification::make()
                ->title('Ranked '.count($this->rankedCandidates).' eligible substitute candidates.')
                ->info()
                ->send();
        } catch (Throwable $e) {
            $this->rankedCandidates = [];
            $this->rankingError = $e->getMessage();
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function assignSubstitute(int $substituteStaffId, AssignSubstituteAction $assignAction): void
    {
        $actor = auth('web')->user();
        if (!$actor instanceof User || $this->timetable_slot_id === null || $this->substitution_date === null) {
            return;
        }

        try {
            /** @var TimetableSlot $slot */
            $slot = TimetableSlot::query()->findOrFail((int) $this->timetable_slot_id);
            $assignment = $assignAction->execute(
                slot: $slot,
                substitutionDate: $this->substitution_date,
                substituteStaffId: $substituteStaffId,
                actorUserId: (int) $actor->id,
                actorRole: $actor->getRoleNames()->first(),
            );

            Notification::make()
                ->title("Substitute Assignment #{$assignment->id} confirmed cleanly.")
                ->success()
                ->send();

            $this->rankedCandidates = [];
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function cancelAssignment(int $assignmentId, AssignSubstituteAction $assignAction): void
    {
        $actor = auth('web')->user();
        if (!$actor instanceof User) {
            return;
        }

        try {
            /** @var SubstitutionAssignment $assignment */
            $assignment = SubstitutionAssignment::query()->findOrFail($assignmentId);
            $assignAction->cancel(
                assignment: $assignment,
                actorUserId: (int) $actor->id,
                actorRole: $actor->getRoleNames()->first(),
            );

            Notification::make()
                ->title("Substitution Assignment #{$assignmentId} cancelled cleanly. Slot can now be reassigned.")
                ->warning()
                ->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function saveAllocatorRules(TenantSettingService $settingService): void
    {
        if ($this->campus_id === null) {
            return;
        }

        $settingService->putGroup(
            campusId: $this->campus_id,
            group: TenantSettingService::GROUP_SUBSTITUTION,
            key: TenantSettingService::KEY_RULES,
            value: [
                'max_daily_substitutions' => max(1, (int) $this->max_daily_substitutions),
                'max_weekly_substitutions' => max(1, (int) $this->max_weekly_substitutions),
                'morning_leave_cutoff' => trim($this->morning_leave_cutoff) !== '' ? trim($this->morning_leave_cutoff) : '07:30',
                'weight_same_subject' => max(0, (int) $this->weight_same_subject),
                'weight_same_unit' => max(0, (int) $this->weight_same_unit),
                'weight_low_daily_load' => max(0, (int) $this->weight_low_daily_load),
                'weight_low_weekly_load' => max(0, (int) $this->weight_low_weekly_load),
            ],
        );

        Notification::make()->title('Campus substitute allocator rules saved cleanly.')->success()->send();
    }

    /**
     * @return Collection<int, SubstitutionAssignment>
     */
    #[Computed]
    public function dateSubstitutions(): Collection
    {
        $query = SubstitutionAssignment::query()
            ->with(['timetableSlot.section.academicUnit', 'timetableSlot.subject', 'originalStaff', 'substituteStaff'])
            ->orderByDesc('id');

        if ($this->campus_id !== null) {
            $query->where('campus_id', $this->campus_id);
        }

        if ($this->substitution_date !== null) {
            $query->whereDate('substitution_date', $this->substitution_date);
        }

        return $query->limit(25)->get();
    }

    private function loadRulesForCampus(TenantSettingService $settingService): void
    {
        $rules = $settingService->substitutionRules($this->campus_id);
        $this->max_daily_substitutions = $rules['max_daily_substitutions'];
        $this->max_weekly_substitutions = $rules['max_weekly_substitutions'];
        $this->morning_leave_cutoff = $rules['morning_leave_cutoff'];
        $this->weight_same_subject = $rules['weight_same_subject'];
        $this->weight_same_unit = $rules['weight_same_unit'];
        $this->weight_low_daily_load = $rules['weight_low_daily_load'];
        $this->weight_low_weekly_load = $rules['weight_low_weekly_load'];
    }
}
