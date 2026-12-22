<?php

namespace Modules\Admin\App\Services;

use App\Models\Booking;
use App\Models\BookingPickupPhoto;
use App\Models\LaundryTag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\DatabaseCleanupLog;
use Modules\Admin\Models\Admin;

class TestBookingResetService
{
    public const CONFIRMATION_PHRASE = 'RESET TEST BOOKINGS';

    public function __construct(
        protected DatabaseCleanupService $cleanupService
    ) {}

    /**
     * Strict child-to-parent deletion order. Never uses TRUNCATE or FK check disable.
     *
     * @var array<int, string>
     */
    protected array $resetTablesInOrder = [
        'booking_notification_logs',
        'booking_pickup_photos',
        'laundry_tag_booking_assignments',
        'laundry_tag_events',
        'booking_store_pickup_requests',
        'booking_store_handovers',
        'delivery_assignment_events',
        'booking_store_assignments',
        'booking_collection_otps',
        'booking_invoices',
        'booking_operational_items',
        'booking_operational_categories',
        'booking_audit_logs',
        'refund_transactions',
        'customer_service_claims',
        'customer_wallet_transactions',
        'booking_customer_payments',
        'stripe_webhook_events',
        'store_transactions',
        'store_withdrawal_requests',
        'booking_store_earnings',
        'delivery_person_payouts',
        'delivery_person_withdrawal_requests',
        'delivery_person_settlements',
        'delivery_person_cash_transactions',
        'delivery_person_ledger_entries',
        'booking_financial_settlements',
        'admin_account_transactions',
        'delivery_assignments',
        'bookings',
    ];

    public function verifySafetyGate(): array
    {
        $envStatus = $this->cleanupService->getEnvironmentStatus();
        if (! $envStatus['allowed']) {
            return [
                'allowed' => false,
                'reason' => $envStatus['message'],
                'environment' => $envStatus['environment'],
                'database_name' => $envStatus['database_name'],
                'payment_safe' => false,
                'backup_verified' => false,
            ];
        }

        $conn = (string) config('database.default');
        $dbName = (string) config("database.connections.{$conn}.database", '');
        $approvedDbs = (array) config('database_cleanup.disposable_databases', ['laundry_app', 'freshgolaundry_laundry_app', 'laundry_test', 'laundry_app_test', ':memory:']);
        $isApprovedDb = $conn === 'sqlite' && $dbName === ':memory:'
            || in_array(basename($dbName), $approvedDbs, true)
            || str_ends_with(basename($dbName), '_test');

        if (! $isApprovedDb) {
            return [
                'allowed' => false,
                'reason' => "Database '{$envStatus['database_name']}' is not on the approved disposable database list.",
                'environment' => $envStatus['environment'],
                'database_name' => $envStatus['database_name'],
                'payment_safe' => false,
                'backup_verified' => false,
            ];
        }

        if (Schema::hasTable('payment_gateways')) {
            $liveGateway = DB::table('payment_gateways')
                ->whereIn('gateway_code', ['stripe', 'paypal'])
                ->where('is_active', true)
                ->where('environment', 'live')
                ->first();

            if ($liveGateway) {
                return [
                    'allowed' => false,
                    'reason' => "Blocked: Active payment gateway '{$liveGateway->gateway_code}' is configured in LIVE mode.",
                    'environment' => $envStatus['environment'],
                    'database_name' => $envStatus['database_name'],
                    'payment_safe' => false,
                    'backup_verified' => false,
                ];
            }
        }

        if (Schema::hasTable('booking_customer_payments') && Schema::hasColumn('booking_customer_payments', 'metadata')) {
            $livePayment = DB::table('booking_customer_payments')
                ->whereIn('payment_method', ['stripe', 'paypal'])
                ->where('status', 'confirmed')
                ->where(function ($q) {
                    $q->where('metadata', 'like', '%"livemode":true%')
                        ->orWhere('metadata', 'like', '%"environment":"live"%');
                })
                ->exists();

            if ($livePayment) {
                return [
                    'allowed' => false,
                    'reason' => 'Blocked: Confirmed live-mode Stripe/PayPal payment record detected.',
                    'environment' => $envStatus['environment'],
                    'database_name' => $envStatus['database_name'],
                    'payment_safe' => false,
                    'backup_verified' => false,
                ];
            }
        }

        $backupStatus = $this->cleanupService->verifyBackupStatus();

        return [
            'allowed' => true,
            'reason' => $backupStatus['verified']
                ? 'Environment, disposable database, sandbox payment state, and backup verified.'
                : 'Backup is optional for this disposable test database. Deleted data cannot be recovered without a backup.',
            'environment' => $envStatus['environment'],
            'database_name' => $envStatus['database_name'],
            'payment_safe' => true,
            'backup_verified' => (bool) $backupStatus['verified'],
            'backup_reference' => $backupStatus['backup_reference'] ?? 'optional-not-created',
        ];
    }

    public function buildPreview(bool $clearQrHistory = true, bool $resetTagAllocations = true): array
    {
        $gate = $this->verifySafetyGate();
        $tableCounts = [];
        $totalRows = 0;

        $tables = $this->resetTablesInOrder;
        if ($resetTagAllocations) {
            array_unshift($tables, 'laundry_tag_allocation_items', 'laundry_tag_allocations');
        }

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (! $clearQrHistory && in_array($table, ['laundry_tag_booking_assignments', 'laundry_tag_events'], true)) {
                continue;
            }
            $count = (int) DB::table($table)->count();
            $tableCounts[] = [
                'table' => $table,
                'count' => $count,
            ];
            $totalRows += $count;
        }

        $tagsToRestore = 0;
        if (Schema::hasTable('laundry_tags')) {
            $statuses = $resetTagAllocations
                ? [LaundryTag::STATUS_ALLOCATED, LaundryTag::STATUS_ASSIGNED, LaundryTag::STATUS_AT_STORE, LaundryTag::STATUS_IN_FINAL_DELIVERY, LaundryTag::STATUS_RETIRED]
                : [LaundryTag::STATUS_ASSIGNED, LaundryTag::STATUS_AT_STORE, LaundryTag::STATUS_IN_FINAL_DELIVERY, LaundryTag::STATUS_RETIRED];
            $tagsToRestore = (int) DB::table('laundry_tags')->whereIn('status', $statuses)->count();
        }

        $photoFiles = 0;
        $photoBytes = 0;
        if (Schema::hasTable('booking_pickup_photos')) {
            $photos = BookingPickupPhoto::query()->get(['disk', 'path', 'file_size']);
            foreach ($photos as $photo) {
                $disk = $photo->disk ?: 'local';
                if ($photo->path && Storage::disk($disk)->exists($photo->path)) {
                    $photoFiles++;
                    $photoBytes += (int) ($photo->file_size ?: Storage::disk($disk)->size($photo->path));
                }
            }
        }

        $totalBookings = Schema::hasTable('bookings') ? (int) Booking::query()->count() : 0;
        $previewId = 'cbr_' . Str::random(24);

        if ($gate['allowed']) {
            Cache::put("complete_booking_reset:{$previewId}", [
                'database_name' => $gate['database_name'],
                'environment' => $gate['environment'],
                'total_bookings' => $totalBookings,
                'backup_reference' => $gate['backup_reference'],
            ], now()->addMinutes(15));
        }

        return [
            'gate' => $gate,
            'preview_id' => $previewId,
            'total_bookings' => $totalBookings,
            'total_rows' => $totalRows,
            'table_counts' => $tableCounts,
            'pickup_photo_files' => $photoFiles,
            'pickup_photo_bytes' => $photoBytes,
            'tags_to_restore' => $tagsToRestore,
            'clear_qr_history' => $clearQrHistory,
            'reset_tag_allocations' => $resetTagAllocations,
            'preserved_master_tables' => [
                'users', 'admins', 'stores', 'store_users', 'delivery_persons',
                'services', 'item_categories', 'items', 'discounts', 'payment_gateways',
                'settings', 'homepage_contents', 'laundry_tags (master inventory)',
            ],
        ];
    }

    public function execute(
        string $previewId,
        string $confirmationPhrase,
        string $idempotencyKey,
        Admin $admin,
        bool $clearQrHistory = true,
        bool $resetTagAllocations = true
    ): array
    {
        if (trim($confirmationPhrase) !== self::CONFIRMATION_PHRASE) {
            throw ValidationException::withMessages([
                'confirmation_phrase' => 'Confirmation phrase must match "' . self::CONFIRMATION_PHRASE . '" exactly.',
            ]);
        }

        $gate = $this->verifySafetyGate();
        if (! $gate['allowed']) {
            throw ValidationException::withMessages([
                'reset' => $gate['reason'],
            ]);
        }

        $cached = Cache::pull("complete_booking_reset:{$previewId}");
        if (! is_array($cached) || ($cached['database_name'] ?? null) !== $gate['database_name']) {
            throw ValidationException::withMessages([
                'preview_id' => 'Preview token expired or database state changed. Run a fresh Dry-Run Preview first.',
            ]);
        }

        $photoPaths = Schema::hasTable('booking_pickup_photos')
            ? BookingPickupPhoto::query()->get(['disk', 'path'])->all()
            : [];

        $deletedCounts = [];

        $tables = $this->resetTablesInOrder;
        if ($resetTagAllocations) {
            array_unshift($tables, 'laundry_tag_allocation_items', 'laundry_tag_allocations');
        }

        DB::transaction(function () use (&$deletedCounts, $tables, $clearQrHistory, $resetTagAllocations) {
            foreach ($tables as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                if (! $clearQrHistory && in_array($table, ['laundry_tag_booking_assignments', 'laundry_tag_events'], true)) {
                    continue;
                }
                $deletedCounts[$table] = DB::table($table)->delete();
            }

            if (Schema::hasTable('customer_wallets')) {
                DB::table('customer_wallets')->update([
                    'available_minor' => 0,
                    'reserved_minor' => 0,
                    'total_minor' => 0,
                ]);
            }

            if (Schema::hasTable('store_accounts')) {
                DB::table('store_accounts')->update([
                    'current_balance' => 0,
                    'total_credited' => 0,
                    'total_debited' => 0,
                ]);
            }

            if (Schema::hasTable('admin_accounts')) {
                DB::table('admin_accounts')->update([
                    'current_balance' => DB::raw('opening_balance'),
                    'total_credited' => 0,
                    'total_debited' => 0,
                ]);
            }

            if (Schema::hasTable('laundry_tags')) {
                if ($resetTagAllocations) {
                    DB::table('laundry_tags')
                        ->whereIn('status', [
                            LaundryTag::STATUS_ALLOCATED,
                            LaundryTag::STATUS_ASSIGNED,
                            LaundryTag::STATUS_AT_STORE,
                            LaundryTag::STATUS_IN_FINAL_DELIVERY,
                            LaundryTag::STATUS_RETIRED,
                        ])
                        ->update([
                            'status' => LaundryTag::STATUS_AVAILABLE,
                            'current_delivery_person_id' => null,
                            'current_booking_id' => null,
                            'allocated_at' => null,
                        ]);
                } else {
                    DB::table('laundry_tags')
                        ->whereIn('status', [
                            LaundryTag::STATUS_ASSIGNED,
                            LaundryTag::STATUS_AT_STORE,
                            LaundryTag::STATUS_IN_FINAL_DELIVERY,
                            LaundryTag::STATUS_RETIRED,
                        ])
                        ->update([
                            'status' => DB::raw("CASE WHEN current_delivery_person_id IS NOT NULL THEN 'allocated' ELSE 'available' END"),
                            'current_booking_id' => null,
                        ]);
                }
            }
        });

        $deletedFiles = 0;
        $failedFiles = 0;
        foreach ($photoPaths as $photo) {
            $disk = $photo->disk ?: 'local';
            $path = (string) ($photo->path ?? '');
            if ($path !== '' && ! str_contains($path, '..') && Storage::disk($disk)->exists($path)) {
                if (Storage::disk($disk)->delete($path)) {
                    $deletedFiles++;
                } else {
                    $failedFiles++;
                }
            }
        }

        $totalDeletedRows = array_sum($deletedCounts);

        if (Schema::hasTable('database_cleanup_logs')) {
            DatabaseCleanupLog::create([
                'operation_uuid' => (string) Str::uuid(),
                'preview_id' => $previewId,
                'module' => DatabaseCleanupService::MODULE_BOOKING_SERVICE,
                'cleanup_mode' => 'complete_test_reset',
                'environment' => $gate['environment'],
                'database_name' => $gate['database_name'],
                'status' => 'completed',
                'admin_id' => $admin->id,
                'admin_name' => $admin->name,
                'idempotency_key' => $idempotencyKey,
                'backup_reference' => $gate['backup_reference'],
                'targeted_bookings_count' => (int) ($deletedCounts['bookings'] ?? 0),
                'total_deleted_rows' => $totalDeletedRows,
                'details' => [
                    'deleted_counts' => $deletedCounts,
                    'deleted_files' => $deletedFiles,
                    'failed_files' => $failedFiles,
                ],
            ]);
        }

        return [
            'deleted_counts' => $deletedCounts,
            'bookings_removed' => (int) ($deletedCounts['bookings'] ?? 0),
            'total_deleted_rows' => $totalDeletedRows,
            'pickup_photos_removed' => $deletedFiles,
            'pickup_photos_failed' => $failedFiles,
            'integrity_verified' => (int) DB::table('bookings')->count() === 0,
        ];
    }
}
