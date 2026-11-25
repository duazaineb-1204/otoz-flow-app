<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests to inland companies to move a car from the auction to the yard
 * (PLAN.md 3.4, Inland). One car can have several: choosing another
 * company cancels the open one. The open request is the latest not
 * cancelled.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inland_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inland_company_id')->constrained();
            // same_company, or separate_parties (a sender and a receiver).
            $table->string('party_mode', 20);
            $table->string('sender_name')->nullable();
            $table->string('receiver_name')->nullable();
            $table->string('channel', 10);
            // pending → replied, or cancelled / timed_out.
            $table->string('status', 12);
            $table->string('approval_status', 12)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('reply_due_at');
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('timed_out_at')->nullable();
            $table->timestamp('receiver_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['car_id', 'status']);
            $table->index(['status', 'reply_due_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inland_requests');
    }
};
