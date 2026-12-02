<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class AppliedState extends StudentLifecycleState
{
    public static string $name = 'applied';

    public static function label(): string
    {
        return 'Applied';
    }
}
