<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class VerifiedState extends StudentLifecycleState
{
    public static string $name = 'verified';

    public static function label(): string
    {
        return 'Verified';
    }
}
