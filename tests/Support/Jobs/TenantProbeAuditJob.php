<?php

declare(strict_types=1);

namespace Tests\Support\Jobs;

use App\Modules\IAM\Services\AuditChainService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TenantProbeAuditJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use SerializesModels;

    public function __construct(
        private readonly string $marker = 'executed_in_queued_tenant',
    ) {}

    public function handle(AuditChainService $auditChainService): void
    {
        $auditChainService->recordTenantAudit(
            eventType: 'queued_job_tenant_probe',
            payload: ['marker' => $this->marker],
        );
    }
}
