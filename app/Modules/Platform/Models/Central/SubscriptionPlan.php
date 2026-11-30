<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SubscriptionPlan (Central DB model — monetary prices stored strictly as BIGINT *_paisa).
 */
class SubscriptionPlan extends CentralModel
{
    protected $table = 'subscription_plans';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'billing_cycle',
        'base_price_paisa',
        'per_student_paisa',
        'max_students',
        'included_modules_json',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price_paisa' => 'integer',
            'per_student_paisa' => 'integer',
            'max_students' => 'integer',
            'included_modules_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<TenantSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class, 'subscription_plan_id');
    }
}
