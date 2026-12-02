<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StaffDepartmentResource\Pages;

use App\Filament\Admin\Resources\StaffDepartmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStaffDepartment extends CreateRecord
{
    protected static string $resource = StaffDepartmentResource::class;
}
