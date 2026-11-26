<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment history (DECISIONS.md D1): every payment set, every reversal and
 * every resolution, with who, when and why. An open reversal after Fully
 * Paid is flagged on the finance row so the rules can block BL Release.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            // payment, reversal or resolved.
            $table->string('kind', 12);
            $table->string('status_before', 20)->nullable();
            $table->string('status_after', 20)->nullable();
            $table->unsignedTinyInteger('percentage_after')->nullable();
            $table->string('reason', 500);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['car_id', 'occurred_at']);
        });

        Schema::table('stage_finances', function (Blueprint $table) {
            $table->timestamp('reversal_open_at')->nullable()->after('payment_set_at');
            $table->index('reversal_open_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stage_finances', function (Blueprint $table) {
            $table->dropIndex(['reversal_open_at']);
            $table->dropColumn('reversal_open_at');
        });
        Schema::dropIfExists('payment_events');
    }
};
