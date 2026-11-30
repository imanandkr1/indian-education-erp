<?php

declare(strict_types=1);

use App\Support\Database\CentralConnection;
use App\Support\Database\TenantConnection;

/**
 * Architecture Tests
 *
 * Verify that code structure conforms to AGENTS.md architectural guardrails
 * and docs/12-testing-strategy.md §1.1 automated rules.
 *
 * Run: php artisan test --testsuite=Arch
 */

// ============================================================================
// 1. Prohibited packages / classes
// ============================================================================

test('barryvdh/laravel-dompdf is not referenced anywhere in app/')
    ->expect('Barryvdh\DomPDF')
    ->not->toBeUsed();

test('DomPDF is not in composer.json require section', function () {
    $packages = getArchComposerPackages();
    expect($packages)->not->toContain('barryvdh/laravel-dompdf');
});

test('nwidart/laravel-modules is not installed (pure PSR-4 modules only)', function () {
    $packages = getArchComposerPackages();
    expect($packages)->not->toContain('nwidart/laravel-modules');
});

// ============================================================================
// 2. Monetary column integrity — AGENTS.md Rule 3
// ============================================================================

test('no float() or double() columns in central migrations', function () {
    $files = archGetMigrationFiles('database/migrations');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        expect($content)
            ->not->toContain('->float(')
            ->not->toContain('->double(');
    }
});

test('no monetary decimal columns in central migrations (only DECIMAL(5,2) for marks is allowed)', function () {
    $files = archGetMigrationFiles('database/migrations');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        $hasBadDecimal = preg_match('/->decimal\((?![\'"][^\']+[\'"],\s*5,\s*2\))/', $content);
        expect((int) $hasBadDecimal)->toBe(
            0,
            'Migration contains a non-approved ->decimal() call. '
            .'Use BIGINT *_paisa for monetary values. '
            .'Only DECIMAL(5, 2) is allowed for marks/percentages.'
        );
    }
});

test('no float() or double() columns in tenant migrations', function () {
    $files = archGetMigrationFiles('database/migrations/tenant');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        expect($content)
            ->not->toContain('->float(')
            ->not->toContain('->double(');
    }
});

test('no monetary decimal columns in tenant migrations', function () {
    $files = archGetMigrationFiles('database/migrations/tenant');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        $hasBadDecimal = preg_match('/->decimal\((?![\'"][^\']+[\'"],\s*5,\s*2\))/', $content);
        expect((int) $hasBadDecimal)->toBe(0);
    }
});

// ============================================================================
// 3. Zero raw Aadhaar — AGENTS.md Rule 4
// ============================================================================

test('no aadhaar_number column defined in any central migration', function () {
    $files = archGetMigrationFiles('database/migrations');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        expect($content)
            ->not->toContain('aadhaar_number')
            ->not->toContain('aadhar_number');
    }
});

test('no raw aadhaar storage in tenant migrations', function () {
    $files = archGetMigrationFiles('database/migrations/tenant');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        expect($content)
            ->not->toContain('aadhaar_number')
            ->not->toContain('aadhar_number');
    }
});

// ============================================================================
// 4. No tenant_id columns in Tenant DB migrations — AGENTS.md Rule 1
// ============================================================================

test('tenant migrations do not contain tenant_id columns', function () {
    $files = archGetMigrationFiles('database/migrations/tenant');
    expect($files)->not->toBeEmpty();

    foreach ($files as $content) {
        expect($content)->not->toContain("'tenant_id'");
    }
});

// ============================================================================
// 5. Connection & PSR-4 Module Boundary Discipline
// ============================================================================

test('CentralModel uses CentralConnection trait')
    ->expect('App\Support\Database\CentralModel')
    ->toUse('App\Support\Database\CentralConnection');

test('TenantModel uses TenantConnection trait')
    ->expect('App\Support\Database\TenantModel')
    ->toUse('App\Support\Database\TenantConnection');

test('all Central module models resolve CentralConnection trait at runtime', function () {
    $centralModelFiles = glob(app_path('Modules/*/Models/Central/*.php')) ?: [];
    expect($centralModelFiles)->not->toBeEmpty();

    foreach ($centralModelFiles as $file) {
        $relative = str_replace([app_path().DIRECTORY_SEPARATOR, '.php', '/'], ['', '', '\\'], $file);
        $class = 'App\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
        $traits = class_uses_recursive($class);

        expect(array_key_exists(CentralConnection::class, $traits))->toBeTrue(
            "Central model [{$class}] must use CentralConnection (directly or via CentralModel)."
        );
    }
});

test('all Tenant module models resolve TenantConnection trait at runtime', function () {
    $tenantModelFiles = glob(app_path('Modules/*/Models/Tenant/*.php')) ?: [];
    expect($tenantModelFiles)->not->toBeEmpty();

    foreach ($tenantModelFiles as $file) {
        $relative = str_replace([app_path().DIRECTORY_SEPARATOR, '.php', '/'], ['', '', '\\'], $file);
        $class = 'App\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
        $traits = class_uses_recursive($class);

        expect(array_key_exists(TenantConnection::class, $traits))->toBeTrue(
            "Tenant model [{$class}] must use TenantConnection (directly or via TenantModel)."
        );
    }
});

test('PSR-4 module Actions and Services never import another module\'s Models directly', function () {
    $moduleDirs = glob(app_path('Modules/*'), GLOB_ONLYDIR) ?: [];
    expect($moduleDirs)->not->toBeEmpty();

    foreach ($moduleDirs as $moduleDir) {
        $moduleName = basename($moduleDir);
        $codeFiles = array_merge(
            glob($moduleDir.'/Actions/*.php') ?: [],
            glob($moduleDir.'/Services/*.php') ?: [],
        );

        foreach ($codeFiles as $file) {
            $content = (string) file_get_contents($file);
            if (preg_match_all('/^use\s+App\\\\Modules\\\\([A-Za-z0-9_]+)\\\\Models\\\\/m', $content, $matches)) {
                foreach ($matches[1] as $importedModule) {
                    expect($importedModule)->toBe(
                        $moduleName,
                        "Module boundary violation in [{$file}]: imports Models from [{$importedModule}]."
                    );
                }
            }
        }
    }
});

// ============================================================================
// Helper functions
// ============================================================================

/**
 * @return list<string>
 */
function archGetMigrationFiles(string $relativePath): array
{
    $dir = base_path($relativePath);

    if (!is_dir($dir)) {
        return [];
    }

    $files = glob($dir.'/*.php');

    if (!$files) {
        return [];
    }

    return array_map('file_get_contents', $files);
}

/**
 * @return list<string>
 */
function getArchComposerPackages(): array
{
    $composerJson = json_decode(
        (string) file_get_contents(base_path('composer.json')),
        associative: true,
    );

    $require = array_keys($composerJson['require'] ?? []);
    $requireDev = array_keys($composerJson['require-dev'] ?? []);

    return array_values(array_unique([...$require, ...$requireDev]));
}
