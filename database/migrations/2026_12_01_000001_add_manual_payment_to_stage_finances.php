<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment set by hand (PLAN.md 3.4 and 4.3, Finance; conflict C6): where
 * the payment status came from, why, who and when. Without the ledger it
 * is always set by hand, and Finance chase flags these cars.
 *
 * Activity logs get the free-text message PLAN.md 3.5 lists (here: the
 * reason a payment was set by hand).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stage_finances', function (Blueprint $table) {
            // manual, or ledger once a ledger is connected.
            $table->string('payment_source', 10)->nullable()->after('payment_percentage');
            $table->string('payment_reason', 500)->nullable()->after('payment_source');
            $table->foreignId('payment_set_by')->nullable()->after('payment_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('payment_set_at')->nullable()->after('payment_set_by');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->text('message')->nullable()->after('new_value');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('message');
        });

        Schema::table('stage_finances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_set_by');
            $table->dropColumn(['payment_source', 'payment_reason', 'payment_set_at']);
        });
    }
};
