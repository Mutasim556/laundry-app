<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'store_ownership_snapshot')) {
                $table->string('store_ownership_snapshot', 30)->nullable()->index()->after('assigned_store_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (Schema::hasColumn('bookings', 'store_ownership_snapshot')) {
                $table->dropColumn('store_ownership_snapshot');
            }
        });
    }
};
