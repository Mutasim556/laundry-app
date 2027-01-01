<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operational_fine_incidents')) {
            Schema::create('operational_fine_incidents', function (Blueprint $table) {
                $table->id();
                $table->string('incident_reference', 40)->unique();
                $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
                $table->unsignedBigInteger('assignment_id')->nullable()->index();
                $table->unsignedBigInteger('delivery_person_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('job_type', 30); // collection | final_delivery
                $table->string('fine_type', 50)->index();
                $table->string('responsible_party', 30); // delivery_person | customer
                $table->string('status', 30)->default('reported')->index();
                $table->bigInteger('configured_fine_minor')->nullable();
                $table->bigInteger('assessed_minor')->default(0);
                $table->bigInteger('collected_minor')->default(0);
                $table->bigInteger('outstanding_minor')->default(0);
                $table->string('currency', 10)->default('GBP');
                $table->timestamp('arrived_at')->nullable();
                $table->unsignedInteger('contact_attempts_count')->default(0);
                $table->unsignedInteger('waited_minutes')->default(0);
                $table->string('reason', 255);
                $table->json('evidence')->nullable();
                $table->text('admin_notes')->nullable();
                $table->unsignedBigInteger('reported_by_id')->nullable();
                $table->string('reported_by_type', 30)->nullable();
                $table->unsignedBigInteger('reviewed_by_admin_id')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_fine_incidents');
    }
};
