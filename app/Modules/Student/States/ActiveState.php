<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class ActiveState extends StudentLifecycleState
{
    public static string $name = 'active';

    public static function label(): string
    {
        return 'Active';
    }
}
