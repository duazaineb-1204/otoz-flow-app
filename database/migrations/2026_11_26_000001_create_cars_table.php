<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per car (folder): the ticket every stage hangs off (PLAN.md 3.3).
 * Replaces the reference's zoho_new_task plus the parts of otoz.ai's
 * car_detail that Flow uses.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cars', function (Blueprint $table) {
            $table->id();

            // Identity
            $table->string('folder_no', 20)->unique();
            $table->string('reference_no', 60);
            // Stored upper-case without spaces (App\Support\ChassisNo).
            $table->string('chassis_no', 40)->unique();
            $table->string('lot_no', 40)->nullable();
            $table->string('pos_no', 40)->nullable();

            // Vehicle
            $table->foreignId('make_id')->constrained();
            $table->foreignId('car_model_id')->nullable()->constrained();
            $table->string('model_code', 40)->nullable();
            $table->unsignedSmallInteger('registration_year')->nullable();
            $table->unsignedTinyInteger('manufacture_month')->nullable();
            $table->unsignedInteger('mileage_km')->nullable();
            $table->unsignedInteger('engine_cc')->nullable();
            $table->string('fuel_type', 20)->nullable();
            $table->string('transmission', 20)->nullable();
            $table->string('steering', 10)->nullable();
            $table->string('drive', 10)->nullable();
            $table->string('exterior_colour', 40)->nullable();
            $table->string('interior_colour', 40)->nullable();
            $table->unsignedTinyInteger('doors')->nullable();
            $table->unsignedTinyInteger('seats')->nullable();

            // Trade
            $table->foreignId('dealer_id')->nullable()->constrained();
            $table->foreignId('destination_country_id')->nullable()->constrained('countries');
            $table->foreignId('destination_port_id')->nullable()->constrained('ports');
            $table->foreignId('load_port_id')->nullable()->constrained('ports');
            $table->foreignId('auction_site_id')->nullable()->constrained();
            $table->foreignId('shipping_agent_id')->nullable()->constrained();
            $table->foreignId('yard_id')->nullable()->constrained();
            $table->string('purchase_source', 20)->nullable();
            $table->date('purchase_date');
            // Amounts stay in their own currency; nothing is converted.
            $table->decimal('purchase_price', 12, 2);
            $table->char('purchase_currency', 3);
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->char('sale_currency', 3)->nullable();

            // Workflow
            $table->unsignedTinyInteger('current_stage')->default(0);
            $table->timestamp('stage_entered_at')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            // "Client requested inspection (rare case)": inspection even when
            // the destination country does not need it.
            $table->boolean('inspection_override')->default(false);
            $table->boolean('has_shaken')->nullable();

            // Lifecycle
            $table->string('lifecycle_status', 24)->default('active');
            $table->text('cancel_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('cancelled_at_stage')->nullable();
            $table->timestamp('archived_at')->nullable();

            // Internal claims (Completed)
            $table->string('delay_claim_status', 20)->nullable();
            $table->string('rebate_claim_status', 20)->nullable();
            $table->string('shaken_claim_status', 20)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['lifecycle_status', 'current_stage']);
        });

        // Accessories ticked on Add Car (keys from config flow.accessories).
        Schema::create('car_accessories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            $table->string('accessory', 40);
            $table->timestamps();

            $table->unique(['car_id', 'accessory']);
        });

        // Stage 0, Car Sale. Add Car pre-fills it; the stage screen edits it.
        Schema::create('stage_car_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('vehicle_check', 20)->nullable();
            $table->string('import_rule', 20)->nullable();
            $table->string('inspection_required', 3)->nullable();
            $table->string('accessories_required', 3)->nullable();
            $table->boolean('customer_approval')->default(false);
            $table->string('proforma_invoice', 20)->nullable();
            $table->string('auction_payment', 20)->nullable();
            $table->boolean('car_purchased')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stage_car_sales');
        Schema::dropIfExists('car_accessories');
        Schema::dropIfExists('cars');
    }
};
