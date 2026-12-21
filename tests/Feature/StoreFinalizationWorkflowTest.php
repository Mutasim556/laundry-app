<?php

use App\Mail\BookingStoreFinalizedMail;
use App\Models\Booking;
use App\Models\BookingOperationalItem;
use App\Models\BookingPickupPhoto;
use App\Models\BookingStoreHandover;
use App\Models\LaundryTag;
use App\Models\StoreUser;
use App\Services\BookingTagAssignmentService;
use App\Services\CollectionPaymentService;
use App\Services\StoreBookingFinalizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Services\DeliveryLogisticsService;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\Store;

uses(RefreshDatabase::class);

it('executes the v2 collection -> store finalization -> customer email -> final delivery gate workflow', function () {
    Mail::fake();
    Storage::fake('local');

    $admin = Admin::create([
        'name' => 'Workflow Admin',
        'email' => 'wfadmin' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);

    $store = Store::create([
        'name' => 'Workflow Store',
        'slug' => 'wf-store-' . random_int(100, 999),
        'phone' => '01610000002',
        'email' => 'wfstore@example.com',
        'address_line_1' => '1 Store St',
        'city' => 'Manchester',
        'postcode' => 'M1 2PF',
        'country_code' => 'GB',
        'status' => 'active',
        'commission_type' => 'percentage',
        'commission_rate' => 20.00,
    ]);

    $storeUser = StoreUser::create([
        'store_id' => $store->id,
        'name' => 'Store Manager',
        'email' => 'storemgr@example.com',
        'password' => bcrypt('Secret123!'),
        'is_active' => true,
    ]);

    $dp = DeliveryPerson::create([
        'code' => 'DP-' . random_int(1000, 9999),
        'full_name' => 'Collection Rider',
        'date_of_birth' => '1990-01-01',
        'email' => 'dp@example.com',
        'phone_country_code' => '+44',
        'phone' => '07700712346',
        'phone_normalized' => '+447700712346',
        'address_line_1' => '10 High St',
        'city' => 'Manchester',
        'residential_postcode' => 'M1 2PF',
        'work_status' => 'active',
        'availability_status' => 'available',
        'currency' => 'GBP',
        'portal_access_enabled' => true,
        'password' => 'Driver2026',
    ]);

    $booking = Booking::forceCreate([
        'reference' => 'LND-V2-' . random_int(100000, 999999),
        'customer_name' => 'V2 Customer',
        'customer_email' => 'v2cust@example.com',
        'customer_phone' => '+447700900222',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '10 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Wash & Fold']],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'workflow_version' => Booking::WORKFLOW_VERSION_STORE_FINALIZATION,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'confirmed_at' => now(),
    ]);

    DeliveryAssignment::create([
        'assignment_reference' => 'COL-V2-001',
        'booking_id' => $booking->id,
        'delivery_person_id' => $dp->id,
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'status' => DeliveryAssignment::STATUS_ASSIGNED,
        'pickup_location' => '10 High St',
        'destination_location' => 'Workflow Store',
        'rate_minor' => 500,
        'currency' => 'GBP',
        'assigned_by_admin_id' => $admin->id,
    ]);

    // 1. Attach QR Tag BEFORE Confirm Pickup
    $batch = app(\App\Services\LaundryTagService::class)->generateBatch(1, $admin);
    $tag = $batch->tags()->firstOrFail();
    $tag->update([
        'status' => LaundryTag::STATUS_ALLOCATED,
        'current_delivery_person_id' => $dp->id,
    ]);

    app(BookingTagAssignmentService::class)->verifyAndAssignToCollectionBooking($booking, $dp, $tag->tag_code, 'Bag 1', 'manual');
    expect($booking->activeTagAssignments()->count())->toBe(1);

    // 2. Upload Pickup Photo BEFORE Confirm Pickup
    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.pickup-photos.store', $booking), [
            'photos' => [UploadedFile::fake()->image('bag.jpg')],
        ])
        ->assertOk();
    expect(BookingPickupPhoto::where('booking_id', $booking->id)->count())->toBe(1);

    // 3. Old Collection financial finalization is blocked for v2
    expect(fn () => app(CollectionPaymentService::class)->finalizeCollectionBooking($booking, $dp))
        ->toThrow(RuntimeException::class);

    // 4. Confirm Pickup succeeds without finalizing price (after Collection OTP)
    $booking->forceFill(['collection_otp_verified_at' => now()])->save();
    app(CollectionPaymentService::class)->markCollectionPickedUp($booking, $dp);
    $booking->refresh();
    expect($booking->isStoreFinalized())->toBeFalse()
        ->and($booking->booking_status)->toBe(Booking::STATUS_STORE_RECEIVED);

    // 5. Store Handover Accepted
    BookingStoreHandover::create([
        'request_reference' => 'HND-V2-001',
        'idempotency_key' => 'hnd-v2-001',
        'booking_id' => $booking->id,
        'store_id' => $store->id,
        'collection_delivery_person_id' => $dp->id,
        'delivery_person_id' => $dp->id,
        'status' => BookingStoreHandover::STATUS_ACCEPTED,
        'requested_at' => now(),
        'accepted_at' => now(),
        'accepted_by_store_user_id' => $storeUser->id,
    ]);

    // Add operational item
    BookingOperationalItem::create([
        'booking_id' => $booking->id,
        'service_name' => 'Wash & Fold',
        'item_name' => 'Shirt',
        'unit_type' => 'item',
        'quantity' => 5,
        'unit_price_minor' => 1000,
        'line_total_minor' => 5000,
        'pricing_status' => 'priced',
    ]);

    // 6. Save Draft does NOT send email
    app(StoreBookingFinalizationService::class)->saveDraft($booking, $storeUser);
    Mail::assertNothingSent();

    // 7. Store Finalize Booking sends BookingStoreFinalizedMail
    app(StoreBookingFinalizationService::class)->finalize($booking, $storeUser);
    $booking->refresh();
    expect($booking->isStoreFinalized())->toBeTrue()
        ->and($booking->final_amount_minor)->toBeInt();
    Mail::assertSent(BookingStoreFinalizedMail::class, 1);

    // 8. Final Delivery assignment blocked before Store Complete / full payment
    expect(fn () => app(DeliveryLogisticsService::class)->assignToBooking(
        $booking,
        $dp,
        DeliveryAssignment::TYPE_FINAL_DELIVERY,
        $store,
        $admin->id,
        null,
        null,
        'Override'
    ))->toThrow(ValidationException::class);
});
