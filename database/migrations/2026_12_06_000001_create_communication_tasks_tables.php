<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Intercom tasks (PLAN.md 3.6 and 4.7): a task between offices, usually
 * tied to a car, for one or more assignees. Done when any (or every)
 * assignee completes it. Events keep the audit trail.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('communication_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            // call, document, visit, whatsapp, email, follow_up, other.
            $table->string('type', 12);
            $table->text('description')->nullable();
            // A document task completes itself when this document is uploaded.
            $table->string('required_document_type', 30)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            // any or every assignee.
            $table->string('completion_rule', 5)->default('any');
            $table->date('due_on');
            // open or completed.
            $table->string('status', 10)->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_on']);
        });

        Schema::create('communication_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('communication_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // pending, received, completed.
            $table->string('status', 10)->default('pending');
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('note')->nullable();

            $table->unique(['task_id', 'user_id']);
        });

        Schema::create('communication_task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('communication_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 20);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('communication_task_events');
        Schema::dropIfExists('communication_task_assignees');
        Schema::dropIfExists('communication_tasks');
    }
};
