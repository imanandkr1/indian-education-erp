<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenants Table (Central DB)
 *
 * Canonical ERD specification (docs/07-database-erd.md Section 2.2):
 *  - `id` CHAR(36) PK (UUID — stancl/tenancy key)
 *  - `organisation_id` BIGINT UNSIGNED nullable (FK added in Stage 5 when organisations table exists)
 *  - `slug` VARCHAR(64) UNIQUE
 *  - `name` VARCHAR(160)
 *  - `tenancy_db_name` VARCHAR(100) UNIQUE nullable
 *  - `tenancy_mode` ENUM('saas', 'standalone')
 *  - `status` ENUM('provisioning', 'active', 'suspended', 'archived')
 *  - `is_demo_sandbox` BOOLEAN
 *  - `data` JSON nullable
 *
 * AGENTS.md Rule 6: DDL migrations MUST NOT be wrapped in DB::transaction().
 */
return new class extends Migration
{
    /**
     * Explicit central DB connection.
     *
     * @var string
     */
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('tenants', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->unsignedBigInteger('organisation_id')->nullable();
            $table->string('slug', 64)->unique();
            $table->string('name', 160);
            $table->string('tenancy_db_name', 100)->unique()->nullable();
            $table->enum('tenancy_mode', ['saas', 'standalone'])->default('saas');
            $table->enum('status', ['provisioning', 'active', 'suspended', 'archived'])->default('provisioning');
            $table->boolean('is_demo_sandbox')->default(false);
            $table->json('data')->nullable();
            $table->timestamps();

            $table->index(['organisation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenants');
    }
};
