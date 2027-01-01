<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_cancellation_requests')) {
            Schema::create('customer_cancellation_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('request_type', 40)->default('admin_review_request');
                $table->string('status', 40)->default('pending_review')->index();
                $table->string('fine_stage', 40)->default('none');
                $table->bigInteger('fine_configured_minor')->nullable();
                $table->bigInteger('fine_applied_minor')->default(0);
                $table->bigInteger('wallet_released_minor')->default(0);
                $table->bigInteger('refund_amount_minor')->default(0);
                $table->bigInteger('unpaid_fine_minor')->default(0);
                $table->string('currency', 10)->default('GBP');
                $table->string('reason', 120);
                $table->text('description')->nullable();
                $table->string('booking_status_at_request', 50)->nullable();
                $table->json('financial_snapshot')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->unsignedBigInteger('reviewed_by_admin_id')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_cancellation_requests');
    }
};
