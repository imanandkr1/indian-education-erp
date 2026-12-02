<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class AdmittedState extends StudentLifecycleState
{
    public static string $name = 'admitted';

    public static function label(): string
    {
        return 'Admitted';
    }
}
