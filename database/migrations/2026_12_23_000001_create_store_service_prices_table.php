<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_service_prices')) {
            Schema::create('store_service_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
                $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
                $table->string('pricing_method', 20)->default('commission'); // commission | fixed
                $table->unsignedBigInteger('fixed_payout_minor')->nullable();
                $table->string('currency', 10)->default('GBP');
                $table->unsignedBigInteger('created_by_admin_id')->nullable();
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'service_id'], 'ssp_store_service_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_service_prices');
    }
};
