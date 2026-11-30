<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Central Platform Audit Logs, Break-Glass Tokens, Message Credit Allocations,
 * and Tenant Webhook Routes (Central DB).
 *
 * AGENTS.md Rules 3, 5, 6:
 *  - `platform_audit_logs` is append-only (NO updated_at / deleted_at) with SHA-256 chain.
 *  - `platform_break_glass_tokens` stores SHA-256 token hashes only (never plaintext).
 *  - Monetary amounts use signed BIGINT *_paisa.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('platform_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('platform_user_id')->nullable();
            $table->char('target_tenant_id', 36)->nullable();
            $table->string('event_type', 80);
            $table->json('payload_json');
            $table->char('previous_hash', 64);
            $table->char('row_hash', 64)->unique();
            $table->timestamp('occurred_at');

            $table->foreign('platform_user_id')->references('id')->on('platform_users')->nullOnDelete();
            $table->foreign('target_tenant_id')->references('id')->on('tenants')->nullOnDelete();
            $table->index(['target_tenant_id', 'occurred_at'], 'pal_tenant_occurred_idx');
        });

        Schema::connection('central')->create('platform_break_glass_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('platform_user_id');
            $table->char('tenant_id', 36);
            $table->char('token_hash', 64)->unique();
            $table->string('ticket_ref', 80);
            $table->text('reason');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('platform_user_id')->references('id')->on('platform_users')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['platform_user_id', 'tenant_id', 'expires_at'], 'pbgt_user_tenant_exp_idx');
        });

        Schema::connection('central')->create('central_message_credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->bigInteger('credits_allocated');
            $table->enum('allocation_type', ['trial', 'manual_grant', 'wallet_topup'])->default('trial');
            $table->bigInteger('amount_paisa')->default(0);
            $table->unsignedBigInteger('allocated_by');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('allocated_by')->references('id')->on('platform_users')->restrictOnDelete();
            $table->index(['tenant_id', 'created_at'], 'cmca_tenant_created_idx');
        });

        Schema::connection('central')->create('tenant_webhook_routes', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->string('provider', 40);
            $table->string('external_routing_key', 128);
            $table->text('encrypted_webhook_secret');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['provider', 'external_routing_key'], 'twr_provider_routing_unique');
            $table->index(['tenant_id', 'provider'], 'twr_tenant_provider_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_webhook_routes');
        Schema::connection('central')->dropIfExists('central_message_credit_allocations');
        Schema::connection('central')->dropIfExists('platform_break_glass_tokens');
        Schema::connection('central')->dropIfExists('platform_audit_logs');
    }
};
