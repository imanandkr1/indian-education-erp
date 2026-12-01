<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Models\Tenant\AcademicPeriodLock;
use App\Modules\Academic\Models\Tenant\PromotionRule;
use InvalidArgumentException;

class PromotionRuleService
{
    public function __construct(
        private readonly AcademicLockService $lockService,
        private readonly GradingScaleService $gradingScaleService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function save(array $attributes, ?PromotionRule $existing = null): PromotionRule
    {
        $sessionId = (int) ($attributes['academic_session_id'] ?? ($existing !== null ? $existing->academic_session_id : 0));
        $fromUnitId = (int) ($attributes['from_academic_unit_id'] ?? ($existing !== null ? $existing->from_academic_unit_id : 0));
        $toUnitId = array_key_exists('to_academic_unit_id', $attributes)
            ? ($attributes['to_academic_unit_id'] !== null ? (int) $attributes['to_academic_unit_id'] : null)
            : $existing?->to_academic_unit_id;

        if ($toUnitId !== null && $fromUnitId === $toUnitId) {
            throw new InvalidArgumentException('Promotion rule target unit must differ from source unit.');
        }

        $this->lockService->assertPeriodUnlocked($sessionId, AcademicPeriodLock::SCOPE_SESSION_ALL);

        if (isset($attributes['min_attendance_percentage']) && (is_string($attributes['min_attendance_percentage']) || is_int($attributes['min_attendance_percentage']))) {
            $bp = $this->gradingScaleService->parsePercentageToBasisPoints($attributes['min_attendance_percentage']);
            $attributes['min_attendance_percentage'] = $this->gradingScaleService->formatBasisPoints($bp);
        }

        if (isset($attributes['min_pass_percentage']) && (is_string($attributes['min_pass_percentage']) || is_int($attributes['min_pass_percentage']))) {
            $bp = $this->gradingScaleService->parsePercentageToBasisPoints($attributes['min_pass_percentage']);
            $attributes['min_pass_percentage'] = $this->gradingScaleService->formatBasisPoints($bp);
        }

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing->refresh();
        }

        /** @var PromotionRule */
        return PromotionRule::query()->create($attributes);
    }
}
