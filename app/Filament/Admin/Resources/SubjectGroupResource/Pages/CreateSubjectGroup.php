<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubjectGroupResource\Pages;

use App\Filament\Admin\Resources\SubjectGroupResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSubjectGroup extends CreateRecord
{
    protected static string $resource = SubjectGroupResource::class;
}
