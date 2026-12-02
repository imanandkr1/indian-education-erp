<?php

declare(strict_types=1);

namespace App\Modules\Student\States;

class EnquiryState extends StudentLifecycleState
{
    public static string $name = 'enquiry';

    public static function label(): string
    {
        return 'Enquiry';
    }
}
