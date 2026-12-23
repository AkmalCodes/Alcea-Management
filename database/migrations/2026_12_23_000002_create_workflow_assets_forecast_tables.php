<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval requests and their action log, reference number counters, assets and forecasts.
 * Inventory items get a station (who verifies their requests) and a unit cost (the RM value
 * of a stock change, compared with the approval limit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory', function (Blueprint $table) {
            $table->string('station', 20)->default('store')->after('category');
            $table->decimal('unit_cost', 10, 2)->default(0)->after('unit');
        });

        Schema::create('reference_counters', function (Blueprint $table) {
            $table->string('prefix', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['prefix', 'year']);
        });

        Schema::create('workflow_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref_no', 30)->unique();
            $table->string('process', 30);
            // pending -> approved | rejected | cancelled, or returned (back to the requester) -> pending again
            $table->string('status', 20)->default('pending');
            $table->string('station', 20)->nullable();
            $table->string('subject_type', 20)->nullable(); // item | asset
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('summary');
            $table->decimal('value', 12, 2)->default(0);
            $table->json('payload');
            $table->json('route'); // step codes resolved when raised
            $table->string('current_step', 30)->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'process']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('workflow_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_request_id')->constrained()->cascadeOnDelete();
            $table->string('step', 30)->nullable(); // null for raised / cancelled / resubmitted
            // raised | auto | approved | returned | rejected | cancelled | resubmitted | applied
            $table->string('decision', 20);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('user_name')->nullable();
            $table->string('role_name')->nullable();
            $table->text('remark')->nullable();
            $table->json('fields')->nullable();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 30)->unique(); // the register request's reference number
            $table->string('name');
            $table->string('type', 30);
            $table->string('station', 20);
            $table->date('purchase_date')->nullable();
            $table->decimal('cost', 12, 2)->default(0);
            $table->string('supplier')->nullable();
            $table->text('notes')->nullable();
            // active -> damaged -> disposal_pending -> disposed
            $table->string('status', 20)->default('active');
            $table->json('disposal')->nullable(); // method, price, receipt, recipient, remark, photo, date
            $table->timestamps();
        });

        Schema::create('forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_id')->constrained('inventory')->cascadeOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->decimal('quantity', 12, 2);
            $table->string('method', 40)->default('ARIMA(1,1,1)');
            $table->timestamp('generated_at');
            $table->unique(['inventory_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forecasts');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('workflow_actions');
        Schema::dropIfExists('workflow_requests');
        Schema::dropIfExists('reference_counters');
        Schema::table('inventory', fn (Blueprint $table) => $table->dropColumn(['station', 'unit_cost']));
    }
};
