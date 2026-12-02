<?php

declare(strict_types=1);

namespace App\Modules\Academic\Services;

use App\Modules\Academic\Models\Tenant\AcademicSession;
use App\Modules\Academic\Models\Tenant\AcademicUnit;
use App\Modules\Academic\Models\Tenant\Section;
use App\Modules\Academic\Models\Tenant\Subject;

/**
 * Read-only Academic metadata lookup contract returning primitives/arrays
 * so sibling modules never directly import Academic Models.
 */
class AcademicLookupService
{
    public function activeSessionId(): ?int
    {
        $id = AcademicSession::query()->where('is_current', true)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array{id: int, session_code: string, name: string, starts_on: string, ends_on: string, is_current: bool, is_locked: bool}|null
     */
    public function findSessionSummary(int $sessionId): ?array
    {
        $session = AcademicSession::query()->find($sessionId);

        if (!$session instanceof AcademicSession) {
            return null;
        }

        return [
            'id' => (int) $session->id,
            'session_code' => $session->session_code,
            'name' => $session->name,
            'starts_on' => $session->starts_on->toDateString(),
            'ends_on' => $session->ends_on->toDateString(),
            'is_current' => (bool) $session->is_current,
            'is_locked' => (bool) $session->is_locked,
        ];
    }

    /**
     * @return array{id: int, code: string, name: string, is_terminal: bool}|null
     */
    public function resolveUnitByCode(string $code): ?array
    {
        $unit = AcademicUnit::query()->where('code', trim($code))->first();

        if (!$unit instanceof AcademicUnit) {
            return null;
        }

        return [
            'id' => (int) $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'is_terminal' => (bool) $unit->is_terminal,
        ];
    }

    /**
     * @return array{id: int, code: string, name: string, is_terminal: bool}|null
     */
    public function resolveUnitById(int $unitId): ?array
    {
        $unit = AcademicUnit::query()->find($unitId);

        if (!$unit instanceof AcademicUnit) {
            return null;
        }

        return [
            'id' => (int) $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'is_terminal' => (bool) $unit->is_terminal,
        ];
    }

    /**
     * @return array{id: int, campus_id: int, academic_session_id: int, academic_unit_id: int, name: string}|null
     */
    public function resolveSection(int $campusId, int $sessionId, int $academicUnitId, string $name): ?array
    {
        $section = Section::query()
            ->where('campus_id', $campusId)
            ->where('academic_session_id', $sessionId)
            ->where('academic_unit_id', $academicUnitId)
            ->where('name', trim($name))
            ->where('is_active', true)
            ->first();

        if (!$section instanceof Section) {
            return null;
        }

        return [
            'id' => (int) $section->id,
            'campus_id' => (int) $section->campus_id,
            'academic_session_id' => (int) $section->academic_session_id,
            'academic_unit_id' => (int) $section->academic_unit_id,
            'name' => $section->name,
        ];
    }

    /**
     * @return array{id: int, campus_id: int, academic_session_id: int, academic_unit_id: int, name: string}|null
     */
    public function findSectionSummary(int $sectionId): ?array
    {
        $section = Section::query()->find($sectionId);

        if (!$section instanceof Section) {
            return null;
        }

        return [
            'id' => (int) $section->id,
            'campus_id' => (int) $section->campus_id,
            'academic_session_id' => (int) $section->academic_session_id,
            'academic_unit_id' => (int) $section->academic_unit_id,
            'name' => $section->name,
        ];
    }

    /**
     * @return array{id: int, name: string}|null
     */
    public function findSubjectSummary(int $subjectId): ?array
    {
        $row = Subject::query()->find($subjectId);

        return $row ? ['id' => (int) $row->id, 'name' => $row->name] : null;
    }
}
