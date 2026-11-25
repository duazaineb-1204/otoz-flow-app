<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Team messages (PLAN.md 3.6, new): channels (# general, # japan-office,
 * # pakistan-office, # finance) and direct messages between two people.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $table) {
            $table->id();
            // Channels have a key (general …); direct messages have none.
            $table->string('key', 30)->nullable()->unique();
            // channel or direct.
            $table->string('kind', 10);
            $table->timestamps();
        });

        Schema::create('chat_channel_members', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['channel_id', 'user_id']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->foreignId('car_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['channel_id', 'id']);
        });

        $now = now();
        DB::table('chat_channels')->insert(array_map(
            fn (string $key) => ['key' => $key, 'kind' => 'channel', 'created_at' => $now, 'updated_at' => $now],
            ['general', 'japan-office', 'pakistan-office', 'finance'],
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_channel_members');
        Schema::dropIfExists('chat_channels');
    }
};
