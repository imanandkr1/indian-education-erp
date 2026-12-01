<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Exceptions\OverlappingGradingBandException;
use App\Modules\Academic\Models\Tenant\GradingScale;
use App\Modules\Academic\Models\Tenant\GradingScaleBand;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manages configurable GradingScales and non-overlapping DECIMAL(5,2) bands.
 *
 * Safeguard #3: Zero intermediate PHP float arithmetic — percentages and grade points
 * are parsed directly from fixed-decimal strings into integer basis points (0..10000).
 */
class GradingScaleService
{
    public function parsePercentageToBasisPoints(string|int $value): int
    {
        $bp = $this->parseTwoDecimalToBasisPoints($value);

        if ($bp < 0 || $bp > 10000) {
            throw new InvalidArgumentException("Percentage [{$value}] must be between 0.00 and 100.00.");
        }

        return $bp;
    }

    public function parseTwoDecimalToBasisPoints(string|int $value): int
    {
        if (is_int($value)) {
            if ($value < 0) {
                throw new InvalidArgumentException("Negative decimal value [{$value}] is not allowed.");
            }

            return $value * 100;
        }

        if (!preg_match('/^\s*(\d{1,3})(?:\.(\d+))?\s*$/', $value, $matches)) {
            throw new InvalidArgumentException("Invalid fixed-decimal value [{$value}]. Expected up to 2 decimal places.");
        }

        $whole = (int) $matches[1];
        $frac = $matches[2] ?? '';

        if (strlen($frac) > 2 && rtrim(substr($frac, 2), '0') !== '') {
            throw new InvalidArgumentException("Decimal value [{$value}] exceeds DECIMAL(5,2) precision.");
        }

        $fracPadded = str_pad(substr($frac, 0, 2), 2, '0', STR_PAD_RIGHT);

        return ($whole * 100) + (int) $fracPadded;
    }

    public function formatBasisPoints(int $bp): string
    {
        return sprintf('%d.%02d', intdiv($bp, 100), $bp % 100);
    }

    /**
     * Save or update a GradingScale and replace its bands atomically.
     *
     * @param  array<string, mixed>  $scaleAttributes
     * @param  list<array<string, mixed>>  $bands
     *
     * @throws OverlappingGradingBandException|InvalidArgumentException
     */
    public function saveScaleWithBands(array $scaleAttributes, array $bands, ?GradingScale $existingScale = null): GradingScale
    {
        $normalizedBands = $this->validateAndNormalizeBands($bands);

        return DB::connection('tenant')->transaction(function () use ($scaleAttributes, $normalizedBands, $existingScale): GradingScale {
            $boardId = isset($scaleAttributes['board_id'])
                ? (int) $scaleAttributes['board_id']
                : null;
            $isDefault = (bool) ($scaleAttributes['is_default'] ?? false);

            if ($isDefault) {
                $defaultQuery = GradingScale::query()->lockForUpdate();
                $boardId === null
                    ? $defaultQuery->whereNull('board_id')
                    : $defaultQuery->where('board_id', $boardId);

                if ($existingScale !== null) {
                    $defaultQuery->where('id', '!=', $existingScale->id);
                }

                $defaultQuery->update(['is_default' => false]);
            }

            if ($existingScale !== null) {
                $existingScale->update($scaleAttributes);
                $scale = $existingScale->refresh();
                $scale->bands()->delete();
            } else {
                /** @var GradingScale $scale */
                $scale = GradingScale::query()->create($scaleAttributes);
            }

            foreach ($normalizedBands as $band) {
                $scale->bands()->create($band);
            }

            return $scale->load('bands');
        });
    }

    /**
     * Resolve exact GradingScaleBand for a percentage string/int without float drift.
     */
    public function resolveGradeForPercentage(GradingScale $scale, string|int $percentage): ?GradingScaleBand
    {
        $targetBp = $this->parsePercentageToBasisPoints($percentage);

        /** @var GradingScaleBand $band */
        foreach ($scale->bands()->orderByDesc('min_percentage')->get() as $band) {
            $minBp = $this->parsePercentageToBasisPoints((string) $band->min_percentage);
            $maxBp = $this->parsePercentageToBasisPoints((string) $band->max_percentage);

            if ($targetBp >= $minBp && $targetBp <= $maxBp) {
                return $band;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     * @return list<array<string, mixed>>
     *
     * @throws OverlappingGradingBandException|InvalidArgumentException
     */
    public function validateAndNormalizeBands(array $bands): array
    {
        if ($bands === []) {
            throw new InvalidArgumentException('At least one grading band is required.');
        }

        $parsed = [];
        foreach ($bands as $index => $band) {
            $label = trim((string) ($band['grade_label'] ?? ''));
            if ($label === '') {
                throw new InvalidArgumentException("Grading band at index [{$index}] is missing grade_label.");
            }

            $minRaw = $band['min_percentage'] ?? null;
            $maxRaw = $band['max_percentage'] ?? null;
            if (!is_string($minRaw) && !is_int($minRaw)) {
                throw new InvalidArgumentException("Grading band [{$label}] min_percentage must be a decimal string or integer.");
            }
            if (!is_string($maxRaw) && !is_int($maxRaw)) {
                throw new InvalidArgumentException("Grading band [{$label}] max_percentage must be a decimal string or integer.");
            }

            $minBp = $this->parsePercentageToBasisPoints($minRaw);
            $maxBp = $this->parsePercentageToBasisPoints($maxRaw);

            if ($minBp > $maxBp) {
                throw new OverlappingGradingBandException(
                    "Grading band [{$label}] has min_percentage ({$this->formatBasisPoints($minBp)}) greater than max_percentage ({$this->formatBasisPoints($maxBp)})."
                );
            }

            $gradePointRaw = $band['grade_point'] ?? null;
            $gradePointFormatted = null;
            if ($gradePointRaw !== null && $gradePointRaw !== '') {
                if (!is_string($gradePointRaw) && !is_int($gradePointRaw)) {
                    throw new InvalidArgumentException("Grading band [{$label}] grade_point must be a decimal string or integer.");
                }
                $gpBp = $this->parseTwoDecimalToBasisPoints($gradePointRaw);
                if ($gpBp > 99900) {
                    throw new InvalidArgumentException("Grading band [{$label}] grade_point exceeds DECIMAL(5,2).");
                }
                $gradePointFormatted = $this->formatBasisPoints($gpBp);
            }

            $parsed[] = [
                'min_bp' => $minBp,
                'max_bp' => $maxBp,
                'grade_label' => $label,
                'grade_point' => $gradePointFormatted,
                'is_passing' => (bool) ($band['is_passing'] ?? true),
                'remark' => isset($band['remark']) && $band['remark'] !== '' ? (string) $band['remark'] : null,
            ];
        }

        usort($parsed, static fn (array $a, array $b): int => $a['min_bp'] <=> $b['min_bp'] ?: $a['max_bp'] <=> $b['max_bp']);

        $count = count($parsed);
        for ($i = 1; $i < $count; $i++) {
            $prev = $parsed[$i - 1];
            $curr = $parsed[$i];

            if ($curr['min_bp'] <= $prev['max_bp']) {
                throw new OverlappingGradingBandException(
                    sprintf(
                        'Overlapping grading bands [%s] (%s–%s) and [%s] (%s–%s).',
                        $prev['grade_label'],
                        $this->formatBasisPoints($prev['min_bp']),
                        $this->formatBasisPoints($prev['max_bp']),
                        $curr['grade_label'],
                        $this->formatBasisPoints($curr['min_bp']),
                        $this->formatBasisPoints($curr['max_bp']),
                    )
                );
            }
        }

        return array_map(fn (array $row): array => [
            'min_percentage' => $this->formatBasisPoints($row['min_bp']),
            'max_percentage' => $this->formatBasisPoints($row['max_bp']),
            'grade_label' => $row['grade_label'],
            'grade_point' => $row['grade_point'],
            'is_passing' => $row['is_passing'],
            'remark' => $row['remark'],
        ], $parsed);
    }
}
