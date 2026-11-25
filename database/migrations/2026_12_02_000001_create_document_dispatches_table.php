<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Docs Dispatch records (PLAN.md 3.4 and 4.3): each sending of papers to
 * the customer, with the documents in it, how it went, and whether it
 * arrived. The only source of truth: "dispatched", "sent to" and
 * "delivered" are worked out from these rows.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            // Document type keys: export_certificate, english_ec, original_bl, inspection_certificate.
            $table->json('documents');
            // courier or email_whatsapp.
            $table->string('method', 20);
            $table->string('tracking_no', 60)->nullable();
            $table->string('sent_to')->nullable();
            $table->date('dispatched_on');
            // Courier only: when to ask whether it arrived (5 days on).
            $table->date('expected_by')->nullable();
            // pending, received, or not_received (followed up).
            $table->string('receipt_status', 14)->default('pending');
            $table->timestamp('receipt_confirmed_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['car_id', 'receipt_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_dispatches');
    }
};
