<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Exceptions\CyclicAcademicUnitException;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use Illuminate\Support\Facades\DB;

/**
 * Manages AcademicUnits (School "Class" / College "Programme") and enforces
 * Safeguard #2: strict acyclic parent_unit_id ancestry checks.
 */
class AcademicUnitService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): AcademicUnit
    {
        return DB::connection('tenant')->transaction(function () use ($attributes): AcademicUnit {
            $parentId = isset($attributes['parent_unit_id']) ? (int) $attributes['parent_unit_id'] : null;
            $this->assertNoParentCycle(null, $parentId);

            /** @var AcademicUnit */
            return AcademicUnit::query()->create($attributes);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(AcademicUnit $unit, array $attributes): AcademicUnit
    {
        return DB::connection('tenant')->transaction(function () use ($unit, $attributes): AcademicUnit {
            if (array_key_exists('parent_unit_id', $attributes)) {
                $parentId = $attributes['parent_unit_id'] !== null ? (int) $attributes['parent_unit_id'] : null;
                $this->assertNoParentCycle((int) $unit->id, $parentId);
            }

            $unit->update($attributes);

            return $unit->refresh();
        });
    }

    /**
     * Prevent self-parenting (`id === parent_unit_id`) and arbitrary circular chains (`A -> B -> A`).
     *
     * @throws CyclicAcademicUnitException
     */
    public function assertNoParentCycle(?int $unitId, ?int $parentUnitId): void
    {
        if ($parentUnitId === null) {
            return;
        }

        if ($unitId !== null && $unitId === $parentUnitId) {
            throw new CyclicAcademicUnitException(
                "AcademicUnit [{$unitId}] cannot be assigned as its own parent."
            );
        }

        $visited = [];
        if ($unitId !== null) {
            $visited[$unitId] = true;
        }

        $cursorId = $parentUnitId;
        while ($cursorId !== null) {
            if (isset($visited[$cursorId])) {
                throw new CyclicAcademicUnitException(
                    "Circular parent_unit_id hierarchy detected involving AcademicUnit [{$cursorId}]."
                );
            }

            $visited[$cursorId] = true;
            $rawParent = AcademicUnit::query()->whereKey($cursorId)->value('parent_unit_id');
            $cursorId = $rawParent !== null ? (int) $rawParent : null;
        }
    }
}
