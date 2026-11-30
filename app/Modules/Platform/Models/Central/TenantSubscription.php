<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TenantSubscription (Central DB model).
 */
class TenantSubscription extends CentralModel
{
    protected $table = 'tenant_subscriptions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'subscription_plan_id',
        'starts_on',
        'ends_on',
        'trial_ends_on',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'trial_ends_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * @return BelongsTo<SubscriptionPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
