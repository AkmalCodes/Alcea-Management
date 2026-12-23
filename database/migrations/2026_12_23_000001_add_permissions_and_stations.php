<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles become sets of permissions (config/workflows.json), users get a station,
 * and a small key/value table holds settings such as the approval limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('role_name');
            $table->string('description')->nullable()->after('slug');
            $table->json('permissions')->nullable()->after('description');
            $table->boolean('is_system')->default(false)->after('permissions');
        });

        Schema::table('users', function (Blueprint $table) {
            // bar / kitchen / store; empty = every station (owner, inspector).
            $table->string('station', 20)->nullable()->after('role_id');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('station'));
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'description', 'permissions', 'is_system']);
        });
    }
};
