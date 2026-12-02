<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AdmissionEnquiryResource\Pages;

use App\Filament\Admin\Resources\AdmissionEnquiryResource;
use App\Modules\Student\Services\AdmissionsService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateAdmissionEnquiry extends CreateRecord
{
    protected static string $resource = AdmissionEnquiryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AdmissionsService::class)->createEnquiry($data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.campus_id' => $e->getMessage()]);
        }
    }
}
