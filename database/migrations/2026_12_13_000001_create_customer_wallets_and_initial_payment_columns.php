<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_wallets')) {
            Schema::create('customer_wallets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('currency', 10)->default('GBP');
                $table->bigInteger('available_minor')->default(0);
                $table->bigInteger('reserved_minor')->default(0);
                $table->bigInteger('total_minor')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_wallet_transactions')) {
            Schema::create('customer_wallet_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('wallet_id')->constrained('customer_wallets')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
                $table->foreignId('booking_customer_payment_id')->nullable()->constrained('booking_customer_payments')->nullOnDelete();
                $table->string('type', 40)->index();
                $table->string('direction', 16);
                $table->bigInteger('amount_minor');
                $table->string('currency', 10)->default('GBP');
                $table->bigInteger('balance_available_after_minor');
                $table->bigInteger('balance_reserved_after_minor');
                $table->bigInteger('balance_total_after_minor');
                $table->string('status', 20)->default('completed')->index();
                $table->string('payment_gateway', 30)->nullable();
                $table->string('external_reference', 120)->nullable()->index();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by_admin_id')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'initial_payment_required_minor')) {
                    $table->bigInteger('initial_payment_required_minor')->default(0)->after('final_amount_minor');
                }
                if (! Schema::hasColumn('bookings', 'initial_payment_paid_minor')) {
                    $table->bigInteger('initial_payment_paid_minor')->default(0)->after('initial_payment_required_minor');
                }
                if (! Schema::hasColumn('bookings', 'wallet_allocated_minor')) {
                    $table->bigInteger('wallet_allocated_minor')->default(0)->after('initial_payment_paid_minor');
                }
                if (! Schema::hasColumn('bookings', 'initial_payment_status')) {
                    $table->string('initial_payment_status', 30)->default('not_required')->after('wallet_allocated_minor');
                }
                if (! Schema::hasColumn('bookings', 'initial_payment_gateway')) {
                    $table->string('initial_payment_gateway', 30)->nullable()->after('initial_payment_status');
                }
                if (! Schema::hasColumn('bookings', 'initial_payment_paid_at')) {
                    $table->timestamp('initial_payment_paid_at')->nullable()->after('initial_payment_gateway');
                }
            });
        }

        if (Schema::hasTable('booking_customer_payments')) {
            Schema::table('booking_customer_payments', function (Blueprint $table) {
                if (! Schema::hasColumn('booking_customer_payments', 'is_initial_payment')) {
                    $table->boolean('is_initial_payment')->default(false)->after('payment_channel');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('booking_customer_payments') && Schema::hasColumn('booking_customer_payments', 'is_initial_payment')) {
            Schema::table('booking_customer_payments', function (Blueprint $table) {
                $table->dropColumn('is_initial_payment');
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                $cols = array_filter([
                    'initial_payment_required_minor',
                    'initial_payment_paid_minor',
                    'wallet_allocated_minor',
                    'initial_payment_status',
                    'initial_payment_gateway',
                    'initial_payment_paid_at',
                ], fn ($col) => Schema::hasColumn('bookings', $col));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('customer_wallet_transactions');
        Schema::dropIfExists('customer_wallets');
    }
};
