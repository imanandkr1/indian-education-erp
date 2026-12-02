<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class AlumniState extends StudentLifecycleState
{
    public static string $name = 'alumni';

    public static function label(): string
    {
        return 'Alumni';
    }
}
