<?php

use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'cancel-bookings', 'guard_name' => 'admin']);
});

function cancelTestBooking(User $user, string $status = Booking::STATUS_PROCESSING): Booking
{
    return Booking::create([
        'reference' => 'LND-CAN-' . random_int(100000, 999999),
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900111',
        'customer_type' => 'registered',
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

it('allows customer to cancel before collection delivery person assignment and blocks after assignment', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $booking = cancelTestBooking($user, Booking::STATUS_PROCESSING);
    $bookingFinalized = cancelTestBooking($user, Booking::STATUS_FINALIZED);

    // Other user cannot cancel
    $this->actingAs($otherUser, 'web')
        ->postJson(route('orders.cancel', $booking->reference), ['reason' => 'Plans Changed'])
        ->assertForbidden();

    // Eligible user cancels Processing booking via AJAX
    $this->actingAs($user, 'web')
        ->postJson(route('orders.cancel', $booking->reference), ['reason' => 'Plans Changed'])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('booking_status', Booking::STATUS_CANCELLED);

    expect($booking->fresh()->booking_status)->toBe(Booking::STATUS_CANCELLED);

    // Eligible user cancels Finalized pre-assignment booking via AJAX
    $this->actingAs($user, 'web')
        ->postJson(route('orders.cancel', $bookingFinalized->reference), ['reason' => 'Booked by Mistake'])
        ->assertOk()
        ->assertJsonPath('booking_status', Booking::STATUS_CANCELLED);

    // Booking with collection assignment (even if unassigned later) cannot be cancelled by customer
    $booking2 = cancelTestBooking($user, Booking::STATUS_PROCESSING);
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

    DeliveryAssignment::create([
        'assignment_reference' => 'ASG-' . random_int(10000, 99999),
        'booking_id' => $booking2->id,
        'delivery_person_id' => $dp->id,
        'assignment_type' => 'customer_collection',
        'pickup_location' => '10 High St, Manchester',
        'destination_location' => 'Store Hub',
        'status' => 'cancelled',
        'is_current' => false,
    ]);

    $this->actingAs($user, 'web')
        ->postJson(route('orders.cancel', $booking2->reference), ['reason' => 'Plans Changed'])
        ->assertStatus(422);
});

it('allows admin to cancel pre-completed bookings with optional manual charge and blocks completed', function () {
    $admin = Admin::create([
        'name' => 'Cancel Admin',
        'email' => 'cadmin' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['cancel-bookings']);

    $user = User::factory()->create();
    $booking = cancelTestBooking($user, Booking::STATUS_STORE_PROCESSING);

    // Negative charge rejected
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.cancel', $booking), [
            'cancellation_reason' => 'Customer requested',
            'apply_charge' => 1,
            'charge_amount' => -5,
        ])
        ->assertStatus(422);

    // Valid admin cancellation with manual charge
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.cancel', $booking), [
            'cancellation_reason' => 'Customer requested after pickup',
            'apply_charge' => 1,
            'charge_amount' => 5.50,
            'charge_reason' => 'Pickup dispatch fee',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('booking_status', Booking::STATUS_CANCELLED);

    $audit = BookingAuditLog::where('booking_id', $booking->id)->where('action', 'cancelled_by_admin')->firstOrFail();
    expect($audit->changes['manual_charge_minor'])->toBe(550);
    expect($audit->changes['manual_charge_status'])->toBe('recorded_outstanding');
    expect($audit->changes['physical_custody_follow_up_required'])->toBeTrue();

    // Completed booking cannot be cancelled
    $completed = cancelTestBooking($user, Booking::STATUS_COMPLETED);
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.bookings.cancel', $completed), [
            'cancellation_reason' => 'Test',
        ])
        ->assertStatus(422);
});
