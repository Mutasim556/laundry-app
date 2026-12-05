<?php

use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\BookingCustomerPayment;
use App\Models\BookingStoreHandover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\Store;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'manage-bookings', 'guard_name' => 'admin']);
});

function srMakeAdmin(): Admin
{
    $admin = Admin::create([
        'name' => 'Reset Admin',
        'email' => 'sr' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['manage-bookings']);
    return $admin;
}

function srMakeBooking(string $status): Booking
{
    return Booking::create([
        'reference' => 'LND-SR-' . random_int(100000, 999999),
        'customer_name' => 'Test Customer',
        'customer_email' => 'cust@example.com',
        'customer_phone' => '+447700900111',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '10 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Wash']],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => $status,
        'currency' => 'GBP',
        'estimated_amount_minor' => 2500,
        'final_amount_minor' => 2500,
    ]);
}

it('resets un-picked-up booking to processing and records audit log', function () {
    $admin = srMakeAdmin();
    $booking = srMakeBooking(Booking::STATUS_DELIVERY_MAN_PICKED_UP);

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.bookings.stage-reset.options', $booking))
        ->assertOk()
        ->assertJsonPath('status', 'ok');

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.preview', $booking), [
            'target_stage' => Booking::STATUS_PROCESSING,
        ])
        ->assertOk()
        ->assertJsonPath('preview.allowed', true);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.execute', $booking), [
            'target_stage' => Booking::STATUS_PROCESSING,
            'reason' => 'Incorrect Pickup Confirmation',
        ])
        ->assertOk()
        ->assertJsonPath('booking_status', Booking::STATUS_PROCESSING);

    expect($booking->fresh()->booking_status)->toBe(Booking::STATUS_PROCESSING);
    expect(BookingAuditLog::where('booking_id', $booking->id)->where('action', 'stage_reset_by_admin')->exists())->toBeTrue();
});

it('blocks resetting to processing when physical pickup is recorded', function () {
    $admin = srMakeAdmin();
    $booking = srMakeBooking(Booking::STATUS_DELIVERY_MAN_PICKED_UP);
    $dp = DeliveryPerson::create([
        'code' => 'DP-' . random_int(1000, 9999),
        'full_name' => 'Test Rider',
        'date_of_birth' => '1990-01-01',
        'email' => 'dp' . random_int(100, 999) . '@example.com',
        'phone_country_code' => '+44',
        'phone' => '07700712345',
        'phone_normalized' => '+447700712345',
        'address_line_1' => '10 High St',
        'city' => 'Manchester',
        'residential_postcode' => 'M1 2PF',
        'work_status' => 'active',
        'availability_status' => 'available',
        'currency' => 'GBP',
        'portal_access_enabled' => true,
        'password' => 'Driver2026',
    ]);

    DeliveryAssignment::forceCreate([
        'assignment_reference' => 'ASG-' . random_int(10000, 99999),
        'booking_id' => $booking->id,
        'delivery_person_id' => $dp->id,
        'assignment_type' => 'customer_collection',
        'pickup_location' => '10 High St',
        'destination_location' => 'Store Hub',
        'status' => 'picked_up',
        'picked_up_at' => now(),
    ]);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.preview', $booking), [
            'target_stage' => Booking::STATUS_PROCESSING,
        ])
        ->assertOk()
        ->assertJsonPath('preview.allowed', false);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.execute', $booking), [
            'target_stage' => Booking::STATUS_PROCESSING,
            'reason' => 'Incorrect Pickup Confirmation',
        ])
        ->assertStatus(422);
});

it('permanently locks backward stage reset after verified online payment even if refunded', function () {
    $admin = srMakeAdmin();

    // Pending Stripe payment does NOT lock
    $pendingBooking = srMakeBooking(Booking::STATUS_STORE_ASSIGNED);
    BookingCustomerPayment::create([
        'booking_id' => $pendingBooking->id,
        'payment_method' => 'stripe',
        'payment_channel' => 'online',
        'idempotency_key' => 'pay-1',
        'status' => 'pending',
        'amount_minor' => 2500,
        'currency' => 'GBP',
    ]);
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.preview', $pendingBooking), [
            'target_stage' => Booking::STATUS_PROCESSING,
        ])
        ->assertOk()
        ->assertJsonPath('preview.allowed', true);

    // Verified Stripe payment locks backward reset
    $paidBooking = srMakeBooking(Booking::STATUS_STORE_ASSIGNED);
    BookingCustomerPayment::create([
        'booking_id' => $paidBooking->id,
        'payment_method' => 'stripe',
        'payment_channel' => 'online',
        'idempotency_key' => 'pay-2',
        'status' => 'paid',
        'amount_minor' => 2500,
        'currency' => 'GBP',
        'verified_at' => now(),
    ]);
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.preview', $paidBooking), [
            'target_stage' => Booking::STATUS_PROCESSING,
        ])
        ->assertOk()
        ->assertJsonPath('preview.allowed', false)
        ->assertJsonPath('preview.code', 'ONLINE_PAYMENT_STAGE_RESET_LOCKED');

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.execute', $paidBooking), [
            'target_stage' => Booking::STATUS_PROCESSING,
            'reason' => 'Administrative Correction',
        ])
        ->assertStatus(422);

    // Refunded PayPal payment STILL locks backward reset
    $refundedBooking = srMakeBooking(Booking::STATUS_STORE_ASSIGNED);
    BookingCustomerPayment::create([
        'booking_id' => $refundedBooking->id,
        'payment_method' => 'paypal',
        'payment_channel' => 'online',
        'idempotency_key' => 'pay-3',
        'status' => 'refunded',
        'amount_minor' => 2500,
        'currency' => 'GBP',
        'verified_at' => now()->subHour(),
    ]);
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.stage-reset.execute', $refundedBooking), [
            'target_stage' => Booking::STATUS_PROCESSING,
            'reason' => 'Administrative Correction',
        ])
        ->assertStatus(422);
});
