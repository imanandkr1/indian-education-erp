<?php

declare(strict_types=1);

namespace App\Modules\Student\Contracts;

class NullDuesClearanceChecker implements DuesClearanceCheckerInterface
{
    public function checkStudentDues(int $studentId): array
    {
        return [
            'cleared' => true,
            'balance_paisa' => 0,
            'summary' => 'No financial dues (Finance ledger module pending Stage 9).',
        ];
    }
}
