<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class TransferredState extends StudentLifecycleState
{
    public static string $name = 'transferred';

    public static function label(): string
    {
        return 'Transferred (TC Issued)';
    }
}
