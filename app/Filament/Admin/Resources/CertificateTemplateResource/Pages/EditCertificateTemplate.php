<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CertificateTemplateResource\Pages;

use App\Filament\Admin\Resources\CertificateTemplateResource;
use App\Modules\Student\Exceptions\UnsafeCertificateTemplateException;
use App\Modules\Student\Services\CertificateGenerationService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCertificateTemplate extends EditRecord
{
    protected static string $resource = CertificateTemplateResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(CertificateGenerationService::class)->assertTemplateSafe((string) ($data['html_template'] ?? ''));
        } catch (UnsafeCertificateTemplateException $e) {
            throw ValidationException::withMessages(['data.html_template' => $e->getMessage()]);
        }

        return parent::handleRecordUpdate($record, $data);
    }
}
