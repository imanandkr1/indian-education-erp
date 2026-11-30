<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\IAM\Services\AuditVerificationService;
use App\Modules\Platform\Models\Central\Tenant;
use Illuminate\Console\Command;

/**
 * AuditVerifyCommand (`php artisan erp:audit-verify`)
 *
 * Verifies SHA-256 hash-chain continuity across Central `platform_audit_logs`
 * and/or Tenant `audit_logs` tables, returning exit code 1 if any modification,
 * hash mismatch, or row deletion is detected.
 */
class AuditVerifyCommand extends Command
{
    protected $signature = 'erp:audit-verify
        {--central : Verify Central platform_audit_logs only}
        {--tenant= : Verify a specific Tenant ID}
        {--all : Verify Central and all active Tenant audit chains}';

    protected $description = 'Verify SHA-256 hash-chain integrity across Central and Tenant audit logs.';

    /**
     * @var list<string>
     */
    protected $aliases = ['audit:verify-chain'];

    public function handle(AuditVerificationService $verifier): int
    {
        $verifyCentral = (bool) $this->option('central');
        $tenantId = $this->option('tenant');
        $verifyAll = (bool) $this->option('all') || (!$verifyCentral && !$tenantId);

        $failed = false;

        if ($verifyCentral || $verifyAll) {
            $result = $verifier->verifyCentral();
            if ($result['valid']) {
                $this->info(sprintf('[Central] platform_audit_logs OK (%d row(s) verified).', $result['checked_rows']));
            } else {
                $failed = true;
                $this->error('[Central] '.($result['error'] ?? 'Verification failed.'));
            }
        }

        if (is_string($tenantId) && $tenantId !== '') {
            /** @var Tenant|null $tenant */
            $tenant = Tenant::on('central')->find($tenantId);
            if (!$tenant) {
                $this->error("Tenant [{$tenantId}] not found.");

                return self::FAILURE;
            }

            if (!$this->verifyTenant($verifier, $tenant)) {
                $failed = true;
            }
        } elseif ($verifyAll) {
            $tenants = Tenant::on('central')->orderBy('id')->get();
            foreach ($tenants as $tenant) {
                /** @var Tenant $tenant */
                if (!$this->verifyTenant($verifier, $tenant)) {
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function verifyTenant(AuditVerificationService $verifier, Tenant $tenant): bool
    {
        tenancy()->initialize($tenant);

        try {
            $result = $verifier->verifyActiveTenant();

            if ($result['valid']) {
                $this->info(sprintf('[Tenant %s] audit_logs OK (%d row(s) verified).', $tenant->id, $result['checked_rows']));

                return true;
            }

            $this->error(sprintf('[Tenant %s] %s', $tenant->id, $result['error'] ?? 'Verification failed.'));

            return false;
        } finally {
            tenancy()->end();
        }
    }
}
