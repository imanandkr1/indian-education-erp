<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * TenantDemoSeeder — Stage 4 Base Harness
 *
 * Provides a skeleton for realistic Indian institutional demo/sandbox data.
 * This seeder is invokable without errors from Stage 4 onward.
 *
 * Stage 6+: Populate with realistic Indian school data:
 *   - Demo institution: "Springdale Public School, New Delhi"
 *   - Academic sessions: 2024-25, 2025-26
 *   - Classes: I–XII with sections A, B, C
 *   - 500 demo students with realistic Indian names
 *   - Staff members, subject masters, fee structures
 *   - Sample attendance, marks, fee receipts (paisa values)
 *   - Demo admin user with known password (dev-only)
 *
 * AGENTS.md Rule 4: No real Aadhaar/PAN/phone numbers in demo data.
 *                   Use generated/fictional identifiers only.
 */
class TenantDemoSeeder extends Seeder
{
    /**
     * Run the demo seeder for the currently active tenant context.
     */
    public function run(): void
    {
        // TODO: Stage 6+ will populate this with realistic Indian institutional seed data.
        // See docs/12-testing-strategy.md for the full seeder specification.
        $this->command->info('TenantDemoSeeder: Stage 4 harness — no data seeded yet (Stage 6+ populates this).');
    }
}
