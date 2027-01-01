<?php

use App\Models\Booking;
use App\Models\BookingFinalDeliveryPhoto;
use App\Models\BookingStorePickupRequest;
use App\Models\User;
use App\Services\StorePickupDeliveryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\Store;

function makeFinalDp(string $suffix = ''): DeliveryPerson
{
    return DeliveryPerson::create([
        'code' => 'DP-FD-' . strtoupper(uniqid()) . $suffix,
        'full_name' => 'Final Courier ' . $suffix,
        'email' => 'fdp-' . uniqid() . '@test.local',
        'phone' => '07123456789',
        'date_of_birth' => '1990-01-01',
        'address_line_1' => '1 Test St',
        'city' => 'London',
        'residential_postcode' => 'SW1A 1AA',
        'password' => bcrypt('password'),
        'currency' => 'GBP',
        'status' => 'active',
        'portal_enabled' => true,
        'is_active' => true,
        'covered_postcodes' => ['SW1A 1AA'],
    ]);
}

function makeFinalBooking(DeliveryPerson $dp, string $bookingStatus = Booking::STATUS_ON_DELIVERY, string $assignmentStatus = DeliveryAssignment::STATUS_IN_TRANSIT): array
{
    $user = User::factory()->create();
    $store = Store::firstOrCreate(
        ['slug' => 'test-store-fd'],
        ['name' => 'Test Store FD', 'is_active' => true, 'store_type' => 'in_house', 'phone' => '07123456789', 'email' => 'storefd@test.local', 'address_line_1' => '1 Store St', 'postcode' => 'SW1A 1AA', 'city' => 'London']
    );

    $booking = Booking::create([
        'reference' => 'LND-FD-' . strtoupper(uniqid()),
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '07123456789',
        'booking_status' => $bookingStatus,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'subtotal_minor' => 2000,
        'delivery_fee_minor' => 500,
        'total_minor' => 2500,
        'paid_minor' => 2500,
        'address_snapshot' => ['postcode' => 'SW1A 1AA', 'address_line_1' => '10 Downing St'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [],
    ]);

    $assignment = DeliveryAssignment::create([
        'assignment_reference' => 'ASG-FD-' . strtoupper(uniqid()),
        'booking_id' => $booking->id,
        'delivery_person_id' => $dp->id,
        'store_id' => $store->id,
        'assignment_type' => DeliveryAssignment::TYPE_FINAL_DELIVERY,
        'status' => $assignmentStatus,
        'rate_minor' => 400,
        'pickup_location' => 'Test Store FD',
        'destination_location' => '10 Downing St',
        'currency' => 'GBP',
        'assigned_at' => now(),
    ]);

    BookingStorePickupRequest::create([
        'booking_id' => $booking->id,
        'delivery_assignment_id' => $assignment->id,
        'store_id' => $store->id,
        'delivery_person_id' => $dp->id,
        'request_reference' => 'PKR-' . strtoupper(uniqid()),
        'idempotency_key' => 'pkr-' . uniqid(),
        'status' => BookingStorePickupRequest::STATUS_COLLECTED,
        'requested_at' => now()->subHour(),
        'accepted_at' => now()->subMinutes(30),
        'collected_at' => now()->subMinutes(10),
    ]);

    return [$booking, $assignment];
}

test('photo upload rejected before store pickup confirmation and allowed after', function () {
    Storage::fake('local');
    $dp = makeFinalDp('1');
    [$beforeBooking] = makeFinalBooking($dp, Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP, DeliveryAssignment::STATUS_ASSIGNED);

    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $beforeBooking), [
            'photos' => [UploadedFile::fake()->image('proof.jpg')],
        ])
        ->assertStatus(422);

    [$readyBooking] = makeFinalBooking($dp, Booking::STATUS_ON_DELIVERY, DeliveryAssignment::STATUS_IN_TRANSIT);
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $readyBooking), [
            'photos' => [
                UploadedFile::fake()->image('proof1.jpg'),
                UploadedFile::fake()->image('proof2.png'),
            ],
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(BookingFinalDeliveryPhoto::where('booking_id', $readyBooking->id)->count())->toBe(2);
});

test('invalid format, oversized image, and max 10 photos enforced', function () {
    Storage::fake('local');
    $dp = makeFinalDp('2');
    [$booking] = makeFinalBooking($dp);

    // Invalid format
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')],
        ])
        ->assertStatus(422);

    // Oversized (> 5MB)
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->image('huge.jpg')->size(6000)],
        ])
        ->assertStatus(422);

    // Upload 10 photos, then 11th rejected
    $ten = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 10));
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), ['photos' => $ten])
        ->assertOk();

    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->image('p11.jpg')],
        ])
        ->assertStatus(422);
});

test('delivery completion rejected with zero photos and succeeds with valid photo', function () {
    Storage::fake('local');
    $dp = makeFinalDp('3');
    [$booking, $assignment] = makeFinalBooking($dp);
    $svc = app(StorePickupDeliveryService::class);

    expect(fn () => $svc->confirmDeliveredToCustomer($booking, $dp))
        ->toThrow(ValidationException::class, 'Please upload at least one final delivery photo before confirming delivery.');

    expect($booking->fresh()->booking_status)->toBe(Booking::STATUS_ON_DELIVERY);

    // Upload 1 photo
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->image('proof.jpg')],
        ])
        ->assertOk();

    $completed = $svc->confirmDeliveredToCustomer($booking, $dp);
    expect($completed->booking_status)->toBe(Booking::STATUS_COMPLETED);
    expect($assignment->fresh()->status)->toBe(DeliveryAssignment::STATUS_COMPLETED);
});

test('unauthorized dp rejected and deletion blocked after completion', function () {
    Storage::fake('local');
    $dp = makeFinalDp('4');
    $otherDp = makeFinalDp('5');
    [$booking] = makeFinalBooking($dp);

    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.final-delivery-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->image('proof.jpg')],
        ])
        ->assertOk();

    $photo = BookingFinalDeliveryPhoto::where('booking_id', $booking->id)->firstOrFail();

    // Unauthorized DP cannot view or delete
    $this->actingAs($otherDp, 'delivery_person')
        ->get(route('delivery-person.bookings.final-delivery-photos.view', [$booking, $photo]))
        ->assertStatus(403);

    $this->actingAs($otherDp, 'delivery_person')
        ->deleteJson(route('delivery-person.bookings.final-delivery-photos.destroy', [$booking, $photo]))
        ->assertStatus(403);

    // Complete delivery, then deletion is blocked
    app(StorePickupDeliveryService::class)->confirmDeliveredToCustomer($booking, $dp);

    $this->actingAs($dp, 'delivery_person')
        ->deleteJson(route('delivery-person.bookings.final-delivery-photos.destroy', [$booking, $photo]))
        ->assertStatus(422);
});
