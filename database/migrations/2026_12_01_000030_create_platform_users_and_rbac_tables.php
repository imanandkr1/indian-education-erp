<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Central Platform Users & Dedicated Central Spatie RBAC Tables.
 *
 * Central RBAC tables are strictly prefixed with `platform_*` and never collide
 * with Tenant DB `roles` / `permissions` tables.
 *
 * AGENTS.md Rule 6: Never wrap DDL inside DB::transaction().
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('platform_users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 160)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password', 255);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('central')->create('platform_permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 125);
            $table->string('guard_name', 125);
            $table->timestamps();

            $table->unique(['name', 'guard_name'], 'platform_permissions_name_guard_unique');
        });

        Schema::connection('central')->create('platform_roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 125);
            $table->string('guard_name', 125);
            $table->timestamps();

            $table->unique(['name', 'guard_name'], 'platform_roles_name_guard_unique');
        });

        Schema::connection('central')->create('platform_model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type', 160);
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'pmhp_model_id_model_type_index');
            $table->foreign('permission_id', 'pmhp_permission_id_foreign')
                ->references('id')
                ->on('platform_permissions')
                ->cascadeOnDelete();

            $table->primary(['permission_id', 'model_id', 'model_type'], 'pmhp_primary');
        });

        Schema::connection('central')->create('platform_model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type', 160);
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'pmhr_model_id_model_type_index');
            $table->foreign('role_id', 'pmhr_role_id_foreign')
                ->references('id')
                ->on('platform_roles')
                ->cascadeOnDelete();

            $table->primary(['role_id', 'model_id', 'model_type'], 'pmhr_primary');
        });

        Schema::connection('central')->create('platform_role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('permission_id', 'prhp_permission_id_foreign')
                ->references('id')
                ->on('platform_permissions')
                ->cascadeOnDelete();

            $table->foreign('role_id', 'prhp_role_id_foreign')
                ->references('id')
                ->on('platform_roles')
                ->cascadeOnDelete();

            $table->primary(['permission_id', 'role_id'], 'prhp_primary');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('platform_role_has_permissions');
        Schema::connection('central')->dropIfExists('platform_model_has_roles');
        Schema::connection('central')->dropIfExists('platform_model_has_permissions');
        Schema::connection('central')->dropIfExists('platform_roles');
        Schema::connection('central')->dropIfExists('platform_permissions');
        Schema::connection('central')->dropIfExists('platform_users');
    }
};
