<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'workflow_version')) {
                $table->unsignedTinyInteger('workflow_version')->default(1)->after('booking_status');
            }
            if (! Schema::hasColumn('bookings', 'store_finalized_at')) {
                $table->timestamp('store_finalized_at')->nullable()->after('workflow_version');
            }
            if (! Schema::hasColumn('bookings', 'store_finalized_by')) {
                $table->unsignedBigInteger('store_finalized_by')->nullable()->after('store_finalized_at');
            }
            if (! Schema::hasColumn('bookings', 'store_draft_saved_at')) {
                $table->timestamp('store_draft_saved_at')->nullable()->after('store_finalized_by');
            }
            if (! Schema::hasColumn('bookings', 'store_draft_saved_by')) {
                $table->unsignedBigInteger('store_draft_saved_by')->nullable()->after('store_draft_saved_at');
            }
        });

        if (! Schema::hasTable('booking_notification_logs')) {
            Schema::create('booking_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
                $table->string('notification_type', 50); // store_finalized, payment_received
                $table->string('recipient_email')->nullable();
                $table->string('subject')->nullable();
                $table->string('status', 30)->default('pending'); // pending, queued, sent, failed, no_recipient
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('queued_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->text('error_message')->nullable();
                $table->string('triggered_by_type', 40)->nullable(); // store_user, admin, system
                $table->unsignedBigInteger('triggered_by_id')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['booking_id', 'notification_type'], 'bnl_booking_type_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_notification_logs');

        Schema::table('bookings', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('bookings', 'workflow_version') ? 'workflow_version' : null,
                Schema::hasColumn('bookings', 'store_finalized_at') ? 'store_finalized_at' : null,
                Schema::hasColumn('bookings', 'store_finalized_by') ? 'store_finalized_by' : null,
                Schema::hasColumn('bookings', 'store_draft_saved_at') ? 'store_draft_saved_at' : null,
                Schema::hasColumn('bookings', 'store_draft_saved_by') ? 'store_draft_saved_by' : null,
            ]);
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
