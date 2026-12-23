<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The transaction log (append-only: the app never edits or deletes a row) and the
 * "reports to" line that decides whose entries a manager may read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at')->index();
            // Name and role are copied in, so the log still reads right after a rename or a role change.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('role_name')->nullable();
            $table->string('event', 60)->index();
            $table->string('group', 30)->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('reference', 40)->nullable()->index();
            $table->string('station', 20)->nullable();
            $table->string('summary', 255);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('reports_to')->nullable()->after('station')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reports_to');
        });
        Schema::dropIfExists('audit_logs');
    }
};
