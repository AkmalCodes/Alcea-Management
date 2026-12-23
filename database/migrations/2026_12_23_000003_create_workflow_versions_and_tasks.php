<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow versions (the steps of each process, edited in workflow setup) and workflow tasks
 * (one row per receiver per step). Requests are pinned to the version they were raised on,
 * and users can be made inactive (an inactive user gets no tasks and cannot log in).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->id();
            $table->string('process', 30);
            $table->unsignedInteger('version');
            $table->json('steps');
            $table->string('status', 20)->default('draft'); // draft | published | retired
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['process', 'version']);
            $table->index(['process', 'status']);
        });

        Schema::create('workflow_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_request_id')->constrained()->cascadeOnDelete();
            $table->string('step', 30)->nullable(); // null = the requester's "resubmit" task after a return
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('open'); // open | done | closed
            $table->timestamp('due_at')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->string('closed_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['workflow_request_id', 'status']);
        });

        Schema::table('workflow_requests', function (Blueprint $table) {
            $table->foreignId('workflow_version_id')->nullable()->after('process')->constrained()->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('station');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('active'));
        Schema::table('workflow_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workflow_version_id');
        });
        Schema::dropIfExists('workflow_tasks');
        Schema::dropIfExists('workflow_versions');
    }
};
