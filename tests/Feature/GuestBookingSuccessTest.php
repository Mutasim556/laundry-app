<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows authorized guest checkout session to view booking success page and blocks unauthorized guests', function () {
    $bookingA = Booking::forceCreate([
        'reference' => 'LND-GUEST-001',
        'customer_name' => 'Guest A',
        'customer_email' => 'guesta@example.com',
        'customer_phone' => '+447700900001',
        'customer_type' => 'guest',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'paid',
        'booking_status' => Booking::STATUS_CONFIRMED,
        'currency' => 'GBP',
        'confirmed_at' => now(),
    ]);

    $bookingB = Booking::forceCreate([
        'reference' => 'LND-GUEST-002',
        'customer_name' => 'Guest B',
        'customer_email' => 'guestb@example.com',
        'customer_phone' => '+447700900002',
        'customer_type' => 'guest',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'paid',
        'booking_status' => Booking::STATUS_CONFIRMED,
        'currency' => 'GBP',
        'confirmed_at' => now(),
    ]);

    // Unauthorized guest without session grant -> 403
    $this->get(route('booking.success', $bookingA->reference))
        ->assertForbidden();

    // Authorized guest with session grant for bookingA -> 200 on bookingA, 403 on bookingB
    $this->withSession(['last_confirmed_booking_reference' => $bookingA->reference])
        ->get(route('booking.success', $bookingA->reference))
        ->assertOk()
        ->assertSee($bookingA->reference);

    $this->withSession(['last_confirmed_booking_reference' => $bookingA->reference])
        ->get(route('booking.success', $bookingB->reference))
        ->assertForbidden();
});
