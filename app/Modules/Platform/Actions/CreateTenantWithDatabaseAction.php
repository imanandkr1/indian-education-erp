<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Events\TenantProvisioned;
use App\Modules\Platform\Models\Central\Tenant;
use App\Modules\Platform\Models\Tenant\Campus;
use App\Modules\Platform\Models\Tenant\Institution;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Provisions a new Tenant record, primary Domain, MySQL database, runs
 * `erp:tenants-migrate`, and initializes baseline Institution, primary Campus,
 * and Spatie RBAC matrix inside the newly created Tenant DB.
 *
 * Note (AGENTS.md Rule 6): MySQL CREATE DATABASE performs implicit commit and
 * cannot run inside DB::transaction(); cleanup on DDL failure drops half-created DB.
 */
class CreateTenantWithDatabaseAction
{
    /**
     * @param  array{
     *     name: string,
     *     slug: string,
     *     domain: string,
     *     organisation_id?: int|null,
     *     tenancy_mode?: string,
     *     is_demo_sandbox?: bool,
     *     tenancy_db_name?: string|null,
     *     udise_code?: string|null,
     *     primary_campus_name?: string,
     *     primary_campus_code?: string,
     *     feature_flags?: array<string, bool>,
     * }  $data
     */
    public function execute(array $data): Tenant
    {
        $tenantId = (string) Str::uuid();
        $slug = Str::slug($data['slug']);
        $dbName = $data['tenancy_db_name'] ?? ('erp_tenant_'.str_replace('-', '_', $slug));
        $dbName = preg_replace('/[^a-zA-Z0-9_]/', '_', $dbName) ?? $dbName;

        $tenant = DB::connection('central')->transaction(function () use ($tenantId, $slug, $dbName, $data): Tenant {
            /** @var Tenant $tenant */
            $tenant = Tenant::on('central')->create([
                'id' => $tenantId,
                'organisation_id' => $data['organisation_id'] ?? null,
                'slug' => $slug,
                'name' => $data['name'],
                'tenancy_db_name' => $dbName,
                'tenancy_mode' => $data['tenancy_mode'] ?? 'saas',
                'status' => 'provisioning',
                'is_demo_sandbox' => (bool) ($data['is_demo_sandbox'] ?? false),
                'data' => [],
            ]);

            $tenant->domains()->create([
                'domain' => strtolower(trim($data['domain'])),
                'is_primary' => true,
                'is_custom_domain' => false,
            ]);

            foreach ($data['feature_flags'] ?? ['core_platform' => true] as $moduleKey => $enabled) {
                $tenant->featureFlags()->create([
                    'module_key' => (string) $moduleKey,
                    'is_enabled' => (bool) $enabled,
                ]);
            }

            return $tenant;
        });

        // Create physical database outside SQL transaction (MySQL DDL auto-commits).
        $manager = $tenant->database()->manager();
        if (!$manager->databaseExists($dbName)) {
            $manager->createDatabase($tenant);
        }

        $exitCode = Artisan::call('erp:tenants-migrate', [
            '--tenants' => $tenant->id,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException(
                "Tenant migrations failed for [{$tenant->id}]: ".Artisan::output()
            );
        }

        // Initialize baseline Institution, Primary Campus, and RBAC inside Tenant DB.
        tenancy()->initialize($tenant);

        try {
            $institution = Institution::query()->create([
                'name' => $data['name'],
                'udise_code' => $data['udise_code'] ?? null,
                'timezone' => 'Asia/Kolkata',
                'default_locale' => 'en',
            ]);

            Campus::query()->create([
                'institution_id' => $institution->id,
                'code' => $data['primary_campus_code'] ?? 'MAIN',
                'name' => $data['primary_campus_name'] ?? 'Main Campus',
                'is_primary' => true,
                'is_active' => true,
            ]);

            (new RolePermissionSeeder)->run();
        } finally {
            tenancy()->end();
        }

        $tenant->update(['status' => 'active']);

        event(new TenantProvisioned($tenant->id, strtolower(trim($data['domain']))));

        return $tenant->refresh();
    }
}
