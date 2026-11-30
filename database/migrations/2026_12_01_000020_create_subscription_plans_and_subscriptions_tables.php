<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Subscription Plans, Tenant Subscriptions, and Tenant Feature Flags (Central DB).
 *
 * AGENTS.md Rule 3: Monetary amounts strictly signed BIGINT *_paisa.
 * AGENTS.md Rule 6: Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->enum('billing_cycle', ['monthly', 'annual', 'custom'])->default('annual');
            $table->bigInteger('base_price_paisa')->default(0);
            $table->bigInteger('per_student_paisa')->default(0);
            $table->unsignedInteger('max_students')->default(2000);
            $table->json('included_modules_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection('central')->create('tenant_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('trial_ends_on')->nullable();
            $table->enum('status', ['trial', 'active', 'past_due', 'cancelled'])->default('trial');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'status']);
        });

        Schema::connection('central')->create('tenant_feature_flags', function (Blueprint $table) {
            $table->id();
            $table->char('tenant_id', 36);
            $table->string('module_key', 64);
            $table->boolean('is_enabled')->default(false);
            $table->json('config_json')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'module_key'], 'tff_tenant_module_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_feature_flags');
        Schema::connection('central')->dropIfExists('tenant_subscriptions');
        Schema::connection('central')->dropIfExists('subscription_plans');
    }
};
