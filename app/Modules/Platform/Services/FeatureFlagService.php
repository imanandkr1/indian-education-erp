<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\Central\TenantFeatureFlag;

class FeatureFlagService
{
    public function isEnabled(string $tenantId, string $moduleKey): bool
    {
        return TenantFeatureFlag::on('central')
            ->where('tenant_id', $tenantId)
            ->where('module_key', $moduleKey)
            ->where('is_enabled', true)
            ->exists();
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    public function setFlag(string $tenantId, string $moduleKey, bool $enabled, ?array $config = null): TenantFeatureFlag
    {
        return TenantFeatureFlag::on('central')->updateOrCreate(
            ['tenant_id' => $tenantId, 'module_key' => $moduleKey],
            ['is_enabled' => $enabled, 'config_json' => $config],
        );
    }
}
