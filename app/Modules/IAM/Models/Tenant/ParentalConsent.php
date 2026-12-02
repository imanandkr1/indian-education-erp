<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Tenant;

use App\Support\Database\TenantModel;
use Illuminate\Support\Carbon;

/**
 * ParentalConsent (Tenant DB — DPDP Act 2023 Section 9 Consent Foundation).
 *
 * @property int $id
 * @property int $guardian_id
 * @property int $student_id
 * @property string $consent_category
 * @property string $channel
 * @property bool $is_granted
 * @property string $purpose_text
 * @property string $policy_version
 * @property string $verification_method
 * @property Carbon|null $granted_at
 * @property Carbon|null $revoked_at
 */
class ParentalConsent extends TenantModel
{
    protected $table = 'parental_consents';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'guardian_id',
        'student_id',
        'consent_category',
        'channel',
        'is_granted',
        'purpose_text',
        'policy_version',
        'verification_method',
        'granted_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guardian_id' => 'integer',
            'student_id' => 'integer',
            'is_granted' => 'boolean',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
