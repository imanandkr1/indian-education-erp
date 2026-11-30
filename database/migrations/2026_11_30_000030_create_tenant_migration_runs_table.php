<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenant Migration Runs Table (Central DB)
 *
 * Canonical ERD specification (docs/07-database-erd.md Section 2.2):
 * Append-only checkpoint log for the Resumable Tenant-wise Migration Runner.
 *
 * AGENTS.md Rule 6: DDL migrations MUST NOT be wrapped in DB::transaction().
 */
return new class extends Migration
{
    /**
     * @var string
     */
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('tenant_migration_runs', function (Blueprint $table) {
            $table->id();
            $table->char('batch_uuid', 36)->index();
            $table->char('tenant_id', 36);
            $table->string('migration_name', 255);
            $table->enum('status', ['pending', 'running', 'completed', 'failed', 'rolled_back'])
                ->default('pending');
            $table->tinyInteger('attempt_count')->unsigned()->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unique(['batch_uuid', 'tenant_id', 'migration_name'], 'tmr_batch_tenant_migration_unique');
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_migration_runs');
    }
};
