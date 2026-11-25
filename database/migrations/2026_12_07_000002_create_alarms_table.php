<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alarms (PLAN.md 3.6 and 4.5): one row per thing being watched (a car's
 * missing auction sheet, a task's deadline …), with the milestones already
 * alerted, so each fires once. Alert settings live on the user.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('alarms', function (Blueprint $table) {
            $table->id();
            // e.g. "car:12:auction_sheet_missing", "task:4:deadline".
            $table->string('key', 120)->unique();
            $table->foreignId('car_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            // pending → triggered → resolved, or cancelled (closed car).
            $table->string('status', 10)->default('pending');
            $table->json('sent')->nullable();
            $table->timestamp('triggered_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
        });

        Schema::table('users', function (Blueprint $table) {
            // critical, mentions, success (design Account → Alerts); null = all on.
            $table->json('alert_preferences')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('alert_preferences');
        });

        Schema::dropIfExists('alarms');
    }
};
