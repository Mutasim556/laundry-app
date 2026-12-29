<?php

use App\Models\Booking;
use App\Models\CustomerWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Modules\Admin\App\Models\DatabaseBackup;
use Modules\Admin\App\Services\TestBookingResetService;
use Modules\Admin\Models\Admin;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'manage-database-cleanup', 'guard_name' => 'admin']);
    Config::set('database_cleanup.enabled', true);
    Config::set('database_cleanup.require_verified_backup', false);
});

it('blocks complete test booking reset in production environment', function () {
    app()->detectEnvironment(fn () => 'production');
    $gate = app(TestBookingResetService::class)->verifySafetyGate();
    expect($gate['allowed'])->toBeFalse();
});

it('executes complete test booking reset on approved disposable database and preserves master data', function () {
    $admin = Admin::create([
        'name' => 'Cleanup Admin',
        'email' => 'cleanupadmin@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['manage-database-cleanup']);

    Booking::forceCreate([
        'reference' => 'LND-RESET-001',
        'customer_name' => 'Test User',
        'customer_email' => 'test@example.com',
        'customer_phone' => '+447700900001',
        'customer_type' => 'guest',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_PROCESSING,
        'currency' => 'GBP',
    ]);

    $preview = $this->actingAs($admin, 'admin')
        ->postJson(route('admin.database-cleanup.complete-reset.preview'))
        ->assertOk()
        ->json('data');

    expect($preview['total_bookings'])->toBe(1)
        ->and($preview['gate']['allowed'])->toBeTrue();

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.database-cleanup.complete-reset.execute'), [
            'preview_id' => $preview['preview_id'],
            'confirmation_phrase' => 'RESET TEST BOOKINGS',
            'idempotency_key' => 'test-reset-1',
        ])
        ->assertOk()
        ->assertJsonPath('result.bookings_removed', 1)
        ->assertJsonPath('result.integrity_verified', true);

    expect(Booking::count())->toBe(0)
        ->and(Admin::count())->toBe(1);
});
