<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents (PLAN.md 3.6 and 4.6): one row per stored file. A slot counts
 * as uploaded only when a row (and its file) exists. Copy BL keeps every
 * version; yard pictures hold several files, one of them the car's cover.
 *
 * The Japan side of Export Cert also gets "not applicable" switches for
 * its Auction Document and Export Certificate files.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            // Catalogue key (config flow.document_types).
            $table->string('type', 30);
            $table->string('disk', 20);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            // Copy BL: 1, 2, 3 … Every other type stays at 1.
            $table->unsignedSmallInteger('version')->default(1);
            // Set once a reader confirms the file is the chosen type (Scan & Fill).
            $table->boolean('type_checked')->default(false);
            // A yard picture shown as the car's photo.
            $table->boolean('is_cover')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['car_id', 'type']);
            // The same file twice on one car is refused.
            $table->unique(['car_id', 'sha256']);
        });

        Schema::table('stage_export_certs', function (Blueprint $table) {
            $table->boolean('ad_not_applicable')->default(false)->after('ad_received_date');
            $table->boolean('ec_not_applicable')->default(false)->after('ec_expiry_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stage_export_certs', function (Blueprint $table) {
            $table->dropColumn(['ad_not_applicable', 'ec_not_applicable']);
        });

        Schema::dropIfExists('documents');
    }
};
