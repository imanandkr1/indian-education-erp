<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create Organisations Table (Central DB) & Link Tenants Foreign Key.
 *
 * AGENTS.md Rule 6: DDL migrations MUST NOT use DB::transaction().
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 160);
            $table->enum('legal_type', ['trust', 'society', 'company', 'govt'])->default('trust');
            $table->string('contact_email', 160);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->foreign('organisation_id')
                ->references('id')
                ->on('organisations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table) {
            $table->dropForeign(['organisation_id']);
        });

        Schema::connection('central')->dropIfExists('organisations');
    }
};
