<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubjectGroupResource\Pages;

use App\Filament\Admin\Resources\SubjectGroupResource;
use Filament\Resources\Pages\EditRecord;

class EditSubjectGroup extends EditRecord
{
    protected static string $resource = SubjectGroupResource::class;
}
