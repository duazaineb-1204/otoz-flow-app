<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per car for each stage with its own fields (PLAN.md 3.4). Values
 * are plain keys (yes/no, fully_paid, courier …); StageFields lists the
 * allowed ones and StageRules reads them. Car Sale's table came with Add
 * Car; Data Entry's fields live on `cars`; Inland, the inspection-failure
 * records and dispatch records get their own tables in later steps.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 2 Export Cert: Japan side, then Pakistan side, then optional insurance.
        Schema::create('stage_export_certs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('ad_received_date')->nullable();
            $table->date('issue_ec_date')->nullable();
            $table->date('ec_expiry_date')->nullable();
            $table->string('share_ec', 20)->nullable();
            $table->string('english_ec', 20)->nullable();
            $table->string('in_land_transport', 20)->nullable();
            $table->string('insurance_status', 20)->nullable();
            $table->string('insurer', 80)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->char('refund_currency', 3)->nullable();
            $table->string('application_id', 60)->nullable();
            $table->timestamps();
        });

        // 3 Insp & Ship. Repair cycles and re-auction get their own tables.
        Schema::create('stage_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('apply_inspection')->nullable();
            $table->foreignId('inspection_company_id')->nullable()->constrained();
            $table->date('inspection_date')->nullable();
            $table->string('inspection_result', 10)->nullable();
            $table->text('fail_reason')->nullable();
            $table->date('ic_issue_date')->nullable();
            $table->unsignedTinyInteger('ic_validity_months')->nullable();
            $table->date('ic_expiry_date')->nullable();
            $table->string('booking_status', 20)->nullable();
            $table->timestamps();
        });

        // 4 Forwarder
        Schema::create('stage_forwarders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('request_consignee_detail', 20)->nullable();
            $table->string('consignee_name')->nullable();
            $table->string('consignee_phone', 40)->nullable();
            $table->string('consignee_id', 60)->nullable();
            $table->text('consignee_address')->nullable();
            $table->string('company_name')->nullable();
            $table->string('company_email')->nullable();
            $table->string('incorporate_cost', 20)->nullable();
            $table->string('bl_copy_status', 20)->nullable();
            $table->date('bl_copy_issue_date')->nullable();
            $table->string('review_consignee_details', 20)->nullable();
            $table->string('shipping_invoice_status', 20)->nullable();
            $table->string('vessel_name', 80)->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->boolean('car_boarded')->default(false);
            $table->boolean('export_document')->default(false);
            $table->timestamps();
        });

        // 5 Finance
        Schema::create('stage_finances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('share_final_invoice')->default(false);
            $table->string('payment_status', 20)->nullable();
            $table->unsignedTinyInteger('payment_percentage')->nullable();
            $table->boolean('send_docs_approval')->default(false);
            $table->timestamps();
        });

        // 6 BL Release
        Schema::create('stage_bl_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('bl_dispatch_method', 20)->nullable();
            $table->string('bl_courier_tracking_id', 60)->nullable();
            $table->string('bl_delivery_status', 20)->nullable();
            $table->date('dispatch_date')->nullable();
            $table->timestamps();
        });

        // 8 Accessories
        Schema::create('stage_accessories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('acc_required')->nullable();
            $table->date('dispatch_date')->nullable();
            $table->string('tracking_no', 60)->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->timestamps();
        });

        // 9 Completed: the recycle claim.
        Schema::create('stage_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('recycle_fee', 12, 2)->nullable();
            $table->char('recycle_fee_currency', 3)->nullable();
            $table->date('recycle_app_date')->nullable();
            $table->string('recycle_app_status', 20)->nullable();
            $table->string('recycle_payment_received', 20)->nullable();
            $table->timestamps();
        });

        // Who changed what (PLAN.md 3.5). The Activity tab reads it.
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('stage', 20)->nullable();
            $table->string('field', 80)->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['car_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ([
            'activity_logs', 'stage_closings', 'stage_accessories', 'stage_bl_releases',
            'stage_finances', 'stage_forwarders', 'stage_inspections', 'stage_export_certs',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
