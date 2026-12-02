<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\Tenant\TenantSetting;

/**
 * Campus-scoped + institution-fallback settings repository backed by `tenant_settings`.
 */
class TenantSettingService
{
    public const GROUP_TIMETABLE = 'timetable';

    public const KEY_BELL_SCHEDULE = 'bell_schedule';

    public const GROUP_SUBSTITUTION = 'substitution';

    public const KEY_RULES = 'rules';

    public const GROUP_ATTENDANCE = 'attendance';

    public const KEY_CUTOFFS = 'cutoffs';

    /**
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function getGroup(?int $campusId, string $group, string $key, array $default = []): array
    {
        if ($campusId !== null) {
            /** @var TenantSetting|null $campusRow */
            $campusRow = TenantSetting::query()
                ->where('campus_id', $campusId)
                ->where('setting_group', $group)
                ->where('setting_key', $key)
                ->first();

            if ($campusRow !== null && is_array($campusRow->setting_value_json)) {
                return array_replace_recursive($default, $campusRow->setting_value_json);
            }
        }

        /** @var TenantSetting|null $globalRow */
        $globalRow = TenantSetting::query()
            ->whereNull('campus_id')
            ->where('setting_group', $group)
            ->where('setting_key', $key)
            ->first();

        if ($globalRow !== null && is_array($globalRow->setting_value_json)) {
            return array_replace_recursive($default, $globalRow->setting_value_json);
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public function putGroup(?int $campusId, string $group, string $key, array $value): TenantSetting
    {
        $existing = TenantSetting::query()
            ->when(
                $campusId === null,
                static fn ($q) => $q->whereNull('campus_id'),
                static fn ($q) => $q->where('campus_id', $campusId),
            )
            ->where('setting_group', $group)
            ->where('setting_key', $key)
            ->first();

        if ($existing instanceof TenantSetting) {
            $existing->update([
                'setting_value_json' => $value,
                'is_encrypted' => false,
            ]);

            return $existing->refresh();
        }

        /** @var TenantSetting */
        return TenantSetting::query()->create([
            'campus_id' => $campusId,
            'setting_group' => $group,
            'setting_key' => $key,
            'setting_value_json' => $value,
            'is_encrypted' => false,
        ]);
    }

    /**
     * @return array{
     *     shift_start: string,
     *     shift_end: string,
     *     periods: list<array{period_number: int, label: string, starts_at: string, ends_at: string}>
     * }
     */
    public function bellSchedule(?int $campusId): array
    {
        /** @var array{shift_start: string, shift_end: string, periods: list<array{period_number: int, label: string, starts_at: string, ends_at: string}>} $defaults */
        $defaults = [
            'shift_start' => '08:00',
            'shift_end' => '14:00',
            'periods' => [
                ['period_number' => 1, 'label' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:40'],
                ['period_number' => 2, 'label' => 'Period 2', 'starts_at' => '08:40', 'ends_at' => '09:20'],
                ['period_number' => 3, 'label' => 'Period 3', 'starts_at' => '09:20', 'ends_at' => '10:00'],
                ['period_number' => 4, 'label' => 'Period 4', 'starts_at' => '10:00', 'ends_at' => '10:40'],
                ['period_number' => 5, 'label' => 'Period 5', 'starts_at' => '11:00', 'ends_at' => '11:40'],
                ['period_number' => 6, 'label' => 'Period 6', 'starts_at' => '11:40', 'ends_at' => '12:20'],
                ['period_number' => 7, 'label' => 'Period 7', 'starts_at' => '12:20', 'ends_at' => '13:00'],
                ['period_number' => 8, 'label' => 'Period 8', 'starts_at' => '13:00', 'ends_at' => '13:40'],
            ],
        ];

        $stored = $this->getGroup($campusId, self::GROUP_TIMETABLE, self::KEY_BELL_SCHEDULE, $defaults);

        return [
            'shift_start' => (string) ($stored['shift_start'] ?? $defaults['shift_start']),
            'shift_end' => (string) ($stored['shift_end'] ?? $defaults['shift_end']),
            'periods' => is_array($stored['periods'] ?? null) ? array_values($stored['periods']) : $defaults['periods'],
        ];
    }

    /**
     * @return array{
     *     max_daily_substitutions: int,
     *     max_weekly_substitutions: int,
     *     morning_leave_cutoff: string,
     *     weight_same_subject: int,
     *     weight_same_unit: int,
     *     weight_low_daily_load: int,
     *     weight_low_weekly_load: int
     * }
     */
    public function substitutionRules(?int $campusId): array
    {
        $defaults = [
            'max_daily_substitutions' => 2,
            'max_weekly_substitutions' => 6,
            'morning_leave_cutoff' => '08:30',
            'weight_same_subject' => 50,
            'weight_same_unit' => 30,
            'weight_low_daily_load' => 15,
            'weight_low_weekly_load' => 5,
        ];

        $stored = $this->getGroup($campusId, self::GROUP_SUBSTITUTION, self::KEY_RULES, $defaults);

        return [
            'max_daily_substitutions' => max(1, (int) ($stored['max_daily_substitutions'] ?? 2)),
            'max_weekly_substitutions' => max(1, (int) ($stored['max_weekly_substitutions'] ?? 6)),
            'morning_leave_cutoff' => (string) ($stored['morning_leave_cutoff'] ?? '08:30'),
            'weight_same_subject' => max(0, (int) ($stored['weight_same_subject'] ?? 50)),
            'weight_same_unit' => max(0, (int) ($stored['weight_same_unit'] ?? 30)),
            'weight_low_daily_load' => max(0, (int) ($stored['weight_low_daily_load'] ?? 15)),
            'weight_low_weekly_load' => max(0, (int) ($stored['weight_low_weekly_load'] ?? 5)),
        ];
    }
}
