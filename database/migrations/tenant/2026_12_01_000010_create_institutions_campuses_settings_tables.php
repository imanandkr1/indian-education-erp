<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Tenant Core Platform Tables: institutions, campuses, tenant_settings.
 *
 * AGENTS.md Rules 1, 6:
 *  - Isolated inside per-institution Tenant DB (zero institution tenant key).
 *  - Never wrap DDL in DB::transaction().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('udise_code', 32)->nullable();
            $table->string('affiliation_code', 64)->nullable();
            $table->string('timezone', 40)->default('Asia/Kolkata');
            $table->string('default_locale', 10)->default('en');
            $table->string('logo_s3_path', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->string('address', 255)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->cascadeOnDelete();
            $table->string('setting_group', 60);
            $table->string('setting_key', 80);
            $table->json('setting_value_json');
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();

            $table->unique(['campus_id', 'setting_group', 'setting_key'], 'ts_campus_group_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('campuses');
        Schema::dropIfExists('institutions');
    }
};
