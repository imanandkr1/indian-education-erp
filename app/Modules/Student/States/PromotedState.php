<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class PromotedState extends StudentLifecycleState
{
    public static string $name = 'promoted';

    public static function label(): string
    {
        return 'Promoted';
    }
}
