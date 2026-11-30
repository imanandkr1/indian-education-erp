<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TenantWebhookRoute (Central DB model — HMAC secret stored encrypted).
 */
class TenantWebhookRoute extends CentralModel
{
    protected $table = 'tenant_webhook_routes';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'encrypted_webhook_secret',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'provider',
        'external_routing_key',
        'encrypted_webhook_secret',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'encrypted_webhook_secret' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
