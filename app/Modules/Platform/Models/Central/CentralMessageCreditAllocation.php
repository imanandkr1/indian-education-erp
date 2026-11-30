<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models\Central;

use App\Support\Database\CentralModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CentralMessageCreditAllocation (Central DB model).
 */
class CentralMessageCreditAllocation extends CentralModel
{
    public const UPDATED_AT = null;

    protected $table = 'central_message_credit_allocations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'credits_allocated',
        'allocation_type',
        'amount_paisa',
        'allocated_by',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits_allocated' => 'integer',
            'amount_paisa' => 'integer',
            'allocated_by' => 'integer',
            'created_at' => 'datetime',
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
