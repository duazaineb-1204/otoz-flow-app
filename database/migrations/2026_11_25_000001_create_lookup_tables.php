<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference lists that cars point at (PLAN.md 3.2). Entries are switched
 * off with is_active, never deleted, so old cars keep their values.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // Destination countries whose cars need a pre-export inspection.
            $table->boolean('inspection_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // load = Japanese port of loading; destination = where the car ships to.
            $table->string('kind', 12);
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['name', 'kind']);
        });

        Schema::create('makes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('car_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('make_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('model_code', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['make_id', 'name']);
        });

        Schema::create('dealers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inspection_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The destination country the company inspects for, if any.
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inland_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            // How inland requests reach them: email, whatsapp or both.
            $table->string('channel', 10)->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (['auction_sites', 'shipping_agents', 'yards'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ([
            'yards', 'shipping_agents', 'auction_sites', 'inland_companies',
            'inspection_companies', 'dealers', 'car_models', 'makes', 'ports', 'countries',
        ] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
