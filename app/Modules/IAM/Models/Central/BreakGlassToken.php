<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * BreakGlassToken (Central DB model — stores SHA-256 token hash only).
 *
 * @property int $id
 * @property int $platform_user_id
 * @property string $tenant_id
 * @property string $token_hash
 * @property string $ticket_ref
 * @property string $reason
 * @property Carbon|null $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 */
class BreakGlassToken extends CentralModel
{
    public const UPDATED_AT = null;

    protected $table = 'platform_break_glass_tokens';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'platform_user_id',
        'tenant_id',
        'token_hash',
        'ticket_ref',
        'reason',
        'expires_at',
        'revoked_at',
        'last_used_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform_user_id' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function tenant(): BelongsTo
    {
        /** @var class-string<Model> $tenantModel */
        $tenantModel = config('tenancy.tenant_model');

        return $this->belongsTo($tenantModel, 'tenant_id');
    }

    public function isValidFor(int $platformUserId, string $tenantId): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at === null || $this->expires_at->isPast()) {
            return false;
        }

        return (int) $this->platform_user_id === $platformUserId && $this->tenant_id === $tenantId;
    }
}
