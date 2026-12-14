<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booking_pickup_photos')) {
            Schema::create('booking_pickup_photos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
                $table->unsignedBigInteger('delivery_person_id')->index();
                $table->string('disk', 30)->default('local');
                $table->string('path', 255);
                $table->string('original_filename', 255);
                $table->string('mime_type', 100);
                $table->unsignedBigInteger('file_size')->default(0);
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_pickup_photos');
    }
};
