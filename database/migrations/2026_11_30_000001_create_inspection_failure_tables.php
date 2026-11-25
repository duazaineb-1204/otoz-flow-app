<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inspection failure (PLAN.md 3.4 and 4.3, Insp & Ship): the decision on
 * the stage row, one repair cycle per attempt (the only place repair data
 * lives), and the re-auction record with its profit or loss.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stage_inspections', function (Blueprint $table) {
            // repair or re_auction; set once per failure, never changed.
            $table->string('repair_decision', 12)->nullable()->after('fail_reason');
            $table->timestamp('repair_decided_at')->nullable()->after('repair_decision');
            $table->foreignId('repair_decided_by')->nullable()->after('repair_decided_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('inspection_repair_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('cycle_number');
            // open → repair_completed → re_inspection_passed / re_inspection_failed,
            // or abandoned_for_reauction.
            $table->string('status', 24);
            $table->text('failure_reason')->nullable();
            $table->decimal('quoted_cost', 12, 2)->nullable();
            $table->char('quoted_cost_currency', 3)->nullable();
            $table->decimal('actual_cost', 12, 2)->nullable();
            $table->char('actual_cost_currency', 3)->nullable();
            $table->date('repair_date')->nullable();
            $table->text('notes')->nullable();
            // Did the customer approve the cost and a re-inspection (yes / no)?
            $table->string('customer_approval', 3)->nullable();
            $table->boolean('re_inspection_requested')->default(false);
            $table->decimal('re_inspection_cost', 12, 2)->nullable();
            $table->char('re_inspection_cost_currency', 3)->nullable();
            $table->date('re_inspection_date')->nullable();
            $table->string('re_inspection_result', 10)->nullable();
            $table->timestamp('repair_completed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['car_id', 'cycle_number']);
        });

        Schema::create('reauction_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            $table->text('reason')->nullable();
            // requested → completed (sold), or cancelled.
            $table->string('status', 12);
            // local_sale or auction_site_sale.
            $table->string('sale_method', 20)->nullable();
            $table->string('buyer_name')->nullable();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('auction_site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lot_no', 40)->nullable();
            $table->decimal('purchase_price', 14, 2)->nullable();
            $table->char('purchase_currency', 3)->nullable();
            $table->decimal('sale_price', 14, 2)->nullable();
            $table->char('sale_currency', 3)->nullable();
            // Only when purchase and sale share a currency.
            $table->decimal('profit_loss', 14, 2)->nullable();
            $table->char('profit_loss_currency', 3)->nullable();
            $table->date('sale_date')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['car_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reauction_records');
        Schema::dropIfExists('inspection_repair_cycles');

        Schema::table('stage_inspections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repair_decided_by');
            $table->dropColumn(['repair_decision', 'repair_decided_at']);
        });
    }
};
