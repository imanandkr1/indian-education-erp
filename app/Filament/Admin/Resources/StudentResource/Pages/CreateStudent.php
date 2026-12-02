<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\StudentResource\Pages;

use App\Filament\Admin\Resources\StudentResource;
use App\Modules\IAM\Models\Tenant\User;
use App\Modules\Student\Actions\AdmitStudentAction;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth('web')->user();
        $tenantUser = $actor instanceof User ? $actor : null;

        $payload = array_merge($data, [
            'campus_id' => $data['primary_campus_id'] ?? null,
        ]);

        try {
            return app(AdmitStudentAction::class)->execute(
                data: $payload,
                actorUserId: $tenantUser !== null ? (int) $tenantUser->id : 0,
                actorRole: $tenantUser?->getRoleNames()->first(),
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data.full_name' => $e->getMessage()]);
        }
    }
}
