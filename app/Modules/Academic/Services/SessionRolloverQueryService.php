<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Models\Tenant\PromotionRule;
use App\Modules\Academic\Models\Tenant\Section;

/**
 * Provides Stage 6 promotion rules & target section lookups cleanly to Student Session Rollover.
 */
class SessionRolloverQueryService
{
    /**
     * @return array<int, array{
     *     from_academic_unit_id: int,
     *     to_academic_unit_id: int|null,
     *     is_terminal: bool,
     *     min_attendance_percentage: string,
     *     min_pass_percentage: string,
     *     is_auto_promote: bool,
     * }>
     */
    public function getPromotionRulesMap(int $sourceSessionId): array
    {
        $rules = PromotionRule::query()
            ->with('fromUnit')
            ->where('academic_session_id', $sourceSessionId)
            ->get();

        $map = [];
        foreach ($rules as $rule) {
            $map[(int) $rule->from_academic_unit_id] = [
                'from_academic_unit_id' => (int) $rule->from_academic_unit_id,
                'to_academic_unit_id' => $rule->to_academic_unit_id !== null ? (int) $rule->to_academic_unit_id : null,
                'is_terminal' => (bool) ($rule->fromUnit->is_terminal ?? false) || $rule->to_academic_unit_id === null,
                'min_attendance_percentage' => (string) $rule->min_attendance_percentage,
                'min_pass_percentage' => (string) $rule->min_pass_percentage,
                'is_auto_promote' => (bool) $rule->is_auto_promote,
            ];
        }

        return $map;
    }

    public function findTargetSectionId(
        int $campusId,
        int $targetSessionId,
        int $targetUnitId,
        ?string $preferredSectionName = null,
    ): ?int {
        if ($preferredSectionName !== null) {
            $exact = Section::query()
                ->where('campus_id', $campusId)
                ->where('academic_session_id', $targetSessionId)
                ->where('academic_unit_id', $targetUnitId)
                ->where('name', $preferredSectionName)
                ->where('is_active', true)
                ->value('id');

            if ($exact !== null) {
                return (int) $exact;
            }
        }

        $fallback = Section::query()
            ->where('campus_id', $campusId)
            ->where('academic_session_id', $targetSessionId)
            ->where('academic_unit_id', $targetUnitId)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        if ($fallback !== null) {
            return (int) $fallback;
        }

        // Cross-campus progression (e.g., Class 5 JUNIOR -> Class 6 MAIN inside same institution).
        $crossCampus = Section::query()
            ->where('academic_session_id', $targetSessionId)
            ->where('academic_unit_id', $targetUnitId)
            ->where('is_active', true)
            ->when($preferredSectionName !== null, fn ($q) => $q->orderByRaw('name = ? DESC', [$preferredSectionName]))
            ->orderBy('id')
            ->value('id');

        return $crossCampus !== null ? (int) $crossCampus : null;
    }
}
