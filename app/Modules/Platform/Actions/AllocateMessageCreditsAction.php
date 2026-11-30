<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Models\Central\CentralMessageCreditAllocation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AllocateMessageCreditsAction
{
    public function execute(
        string $tenantId,
        int $creditsAllocated,
        int $allocatedByPlatformUserId,
        string $allocationType = 'trial',
        int $amountPaisa = 0,
    ): CentralMessageCreditAllocation {
        if ($creditsAllocated <= 0) {
            throw new InvalidArgumentException('Credits allocated must be greater than zero.');
        }

        return DB::connection('central')->transaction(function () use (
            $tenantId,
            $creditsAllocated,
            $allocatedByPlatformUserId,
            $allocationType,
            $amountPaisa,
        ): CentralMessageCreditAllocation {
            return CentralMessageCreditAllocation::on('central')->create([
                'tenant_id' => $tenantId,
                'credits_allocated' => $creditsAllocated,
                'allocation_type' => $allocationType,
                'amount_paisa' => $amountPaisa,
                'allocated_by' => $allocatedByPlatformUserId,
                'created_at' => now(),
            ]);
        });
    }
}
