<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('delivery_person_assignment_fines');
        Schema::create('delivery_person_assignment_fines', function (Blueprint $table) {
            $table->id();
            $table->string('fine_reference', 64)->unique();
            $table->unsignedBigInteger('booking_id')->index();
            $table->string('booking_reference', 64)->index();
            $table->unsignedBigInteger('outgoing_delivery_person_id');
            $table->unsignedBigInteger('incoming_delivery_person_id');
            $table->unsignedBigInteger('original_assignment_id');
            $table->unsignedBigInteger('new_assignment_id')->nullable()->index();
            $table->string('assignment_type', 40);
            $table->unsignedBigInteger('fine_amount_minor');
            $table->string('currency', 10)->default('GBP');
            $table->text('fine_reason');
            $table->bigInteger('balance_before_minor');
            $table->bigInteger('balance_after_minor');
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('idempotency_key', 128)->unique();
            $table->string('status', 24)->default('applied'); // applied | reversed
            $table->unsignedBigInteger('reversal_ledger_entry_id')->nullable();
            $table->unsignedBigInteger('reversed_by_admin_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_person_assignment_fines');
    }
};
