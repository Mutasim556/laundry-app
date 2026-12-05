<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discounts')) {
            Schema::create('discounts', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->text('description')->nullable();
                $table->enum('discount_type', ['percentage', 'fixed'])->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->enum('fixed_scope', ['per_unit', 'per_line'])->default('per_line');
                $table->string('currency', 10)->default('GBP');
                $table->unsignedInteger('priority')->default(100);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->enum('funding_type', ['fresh_go', 'vendor', 'shared'])->default('fresh_go');
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by_admin_id')->nullable();
                $table->unsignedBigInteger('updated_by_admin_id')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['is_active', 'starts_at', 'ends_at'], 'idx_discounts_schedule');
            });
        }

        if (! Schema::hasTable('discount_targets')) {
            Schema::create('discount_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
                $table->enum('target_type', ['service', 'category', 'item']);
                $table->enum('selection_mode', ['single', 'multiple', 'all'])->default('single');
                $table->unsignedBigInteger('target_id')->nullable();
                $table->timestamps();

                $table->index(['discount_id', 'target_type', 'selection_mode'], 'idx_discount_targets_lookup');
            });
        }

        if (! Schema::hasTable('discount_audit_logs')) {
            Schema::create('discount_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('discount_id')->index();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('action', 40);
                $table->json('changes')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'discount_id')) {
                    $table->unsignedBigInteger('discount_id')->nullable()->after('discount_minor');
                }
                if (! Schema::hasColumn('bookings', 'discount_snapshot')) {
                    $table->json('discount_snapshot')->nullable()->after('fee_snapshot');
                }
            });
        }

        if (Schema::hasTable('booking_operational_items')) {
            Schema::table('booking_operational_items', function (Blueprint $table) {
                if (! Schema::hasColumn('booking_operational_items', 'discount_id')) {
                    $table->unsignedBigInteger('discount_id')->nullable()->after('line_total_minor');
                }
                if (! Schema::hasColumn('booking_operational_items', 'discount_name')) {
                    $table->string('discount_name', 160)->nullable()->after('discount_id');
                }
                if (! Schema::hasColumn('booking_operational_items', 'discount_type')) {
                    $table->string('discount_type', 20)->nullable()->after('discount_name');
                }
                if (! Schema::hasColumn('booking_operational_items', 'discount_value')) {
                    $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
                }
                if (! Schema::hasColumn('booking_operational_items', 'discount_amount_minor')) {
                    $table->integer('discount_amount_minor')->default(0)->after('discount_value');
                }
                if (! Schema::hasColumn('booking_operational_items', 'original_line_total_minor')) {
                    $table->integer('original_line_total_minor')->nullable()->after('discount_amount_minor');
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive rollback intentionally omitted for historical financial snapshots
    }
};
