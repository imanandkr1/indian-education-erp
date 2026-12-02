<?php

declare(strict_types=1);

namespace App\Modules\Student\Contracts;

/**
 * Cross-module dues gate for Transfer Certificate issuance & withdrawal.
 * Stage 7 binds NullDuesClearanceChecker; Stage 9 Finance binds real invoice ledger checks.
 */
interface DuesClearanceCheckerInterface
{
    /**
     * @return array{cleared: bool, balance_paisa: int, summary: string}
     */
    public function checkStudentDues(int $studentId): array;
}
