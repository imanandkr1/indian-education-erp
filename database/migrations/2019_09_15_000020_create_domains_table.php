<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Domains Table (Central DB)
 *
 * Canonical ERD specification (docs/07-database-erd.md Section 2.2).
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
        Schema::connection('central')->create('domains', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36)->index();
            $table->string('domain', 255)->unique();
            $table->boolean('is_primary')->default(true)->comment('Canonical subdomain assigned at registration');
            $table->boolean('is_custom_domain')->default(false)->comment('BYOD custom domain verified by institution');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('domains');
    }
};
