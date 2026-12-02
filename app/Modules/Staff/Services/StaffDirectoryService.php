<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Academic\Services\AcademicLookupService;
use App\Modules\IAM\Services\AuditChainService;
use App\Modules\Platform\Services\CampusQueryService;
use App\Modules\Staff\Events\StaffOnboarded;
use App\Modules\Staff\Models\Tenant\StaffMember;
use App\Support\Security\BlindIndexService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Staff Directory Service — encrypted PAN/bank/salary management, blind-index lookup,
 * and private tenant_s3 profile media storage.
 */
class StaffDirectoryService
{
    public function __construct(
        private readonly BlindIndexService $blindIndexService,
        private readonly AuditChainService $auditChainService,
        private readonly CampusQueryService $campusQueryService,
        private readonly AcademicLookupService $academicLookupService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function save(
        array $attributes,
        ?StaffMember $existing = null,
        ?int $actorUserId = null,
        ?string $actorRole = null,
    ): StaffMember {
        $campusId = (int) ($attributes['primary_campus_id'] ?? ($existing !== null ? $existing->primary_campus_id : 0));

        if (!$this->campusQueryService->isActiveCampus($campusId)) {
            throw new InvalidArgumentException("Target campus [{$campusId}] is inactive or does not exist.");
        }

        // Compute deterministic HMAC-SHA256 blind index whenever pan_number is provided/modified.
        if (array_key_exists('pan_number', $attributes)) {
            $pan = $attributes['pan_number'];
            if (is_string($pan) && trim($pan) !== '') {
                $canonicalPan = strtoupper(trim($pan));
                $attributes['pan_number'] = $canonicalPan;
                $attributes['pan_number_hash'] = $this->blindIndexService->generateHex($canonicalPan);
            } else {
                $attributes['pan_number'] = null;
                $attributes['pan_number_hash'] = null;
            }
        }

        if (
            array_key_exists('encrypted_base_salary_paisa', $attributes)
            && array_key_exists('encrypted_allowances_paisa', $attributes)
            && !array_key_exists('encrypted_gross_salary_paisa', $attributes)
        ) {
            $base = $attributes['encrypted_base_salary_paisa'];
            $allowances = $attributes['encrypted_allowances_paisa'];
            if (is_int($base) || (is_string($base) && ctype_digit($base))) {
                $allowanceInt = (is_int($allowances) || (is_string($allowances) && ctype_digit($allowances))) ? (int) $allowances : 0;
                $attributes['encrypted_gross_salary_paisa'] = (int) $base + $allowanceInt;
            }
        }

        return DB::connection('tenant')->transaction(function () use ($attributes, $existing, $actorUserId, $actorRole, $campusId): StaffMember {
            if ($existing !== null) {
                $existing->update($attributes);
                $staff = $existing->refresh();
                $eventType = 'staff_member_updated';
            } else {
                /** @var StaffMember $staff */
                $staff = StaffMember::query()->create($attributes);
                $eventType = 'staff_member_created';

                event(new StaffOnboarded(
                    staffMemberId: (int) $staff->id,
                    primaryCampusId: $campusId,
                    staffCode: $staff->staff_code,
                ));
            }

            if ($actorUserId !== null) {
                $this->auditChainService->recordTenantAudit(
                    eventType: $eventType,
                    payload: [
                        'staff_member_id' => (int) $staff->id,
                        'staff_code' => $staff->staff_code,
                        'primary_campus_id' => $campusId,
                        'staff_category' => $staff->staff_category,
                        'status' => $staff->status,
                    ],
                    actorUserId: $actorUserId,
                    actorRole: $actorRole,
                    campusId: $campusId,
                    auditableType: StaffMember::class,
                    auditableId: (int) $staff->id,
                );
            }

            return $staff;
        });
    }

    public function findByPanNumber(string $panNumber): ?StaffMember
    {
        $hash = $this->blindIndexService->generateHex($panNumber);

        return StaffMember::query()->where('pan_number_hash', $hash)->first();
    }

    public function uploadPhoto(StaffMember $staff, string $mimeType, string $contents): string
    {
        $extension = match (strtolower(trim($mimeType))) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/png' => 'png',
            default => throw new InvalidArgumentException("Unsupported staff photo MIME type [{$mimeType}]. Only JPEG and PNG are permitted."),
        };

        $relativePath = sprintf('staff/%d/photos/%s.%s', $staff->id, Str::uuid()->toString(), $extension);
        Storage::disk('tenant_s3')->put($relativePath, $contents, ['visibility' => 'private']);

        $staff->update(['photo_s3_path' => $relativePath]);

        return $relativePath;
    }

    /**
     * Resolve AcademicLookupService presence so Stage 7 module container health stays linked cleanly.
     */
    public function activeSessionId(): ?int
    {
        return $this->academicLookupService->activeSessionId();
    }
}
