<?php

use App\Models\Booking;
use App\Models\CustomerWallet;
use App\Models\User;
use App\Services\CustomerWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Admin\Models\Setting;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

test('initial payment is disabled by default and returns zero required', function () {
    $service = app(CustomerWalletService::class);

    expect($service->isInitialPaymentEnabled())->toBeFalse();
    expect($service->calculateRequiredInitialPaymentMinor(10000))->toBe(0);
});

test('initial payment calculation caps at booking total and ignores zero bookings', function () {
    Setting::set(CustomerWalletService::SETTING_ENABLED, '1');
    Setting::set(CustomerWalletService::SETTING_AMOUNT_MINOR, '2000'); // GBP 20.00

    $service = app(CustomerWalletService::class);

    expect($service->isInitialPaymentEnabled())->toBeTrue();
    expect($service->calculateRequiredInitialPaymentMinor(10000))->toBe(2000); // £100 -> £20
    expect($service->calculateRequiredInitialPaymentMinor(1500))->toBe(1500);  // £15 -> £15
    expect($service->calculateRequiredInitialPaymentMinor(0))->toBe(0);        // £0 -> £0
});

test('creditAndReserveForBooking credits wallet, reserves funds, and is idempotent', function () {
    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-TEST-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900001',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    $service = app(CustomerWalletService::class);
    $tx1 = $service->creditAndReserveForBooking(
        $user->id,
        $booking,
        2000,
        'stripe',
        'pi_test_123',
        null,
        'init_pay:test:pi_test_123'
    );

    // Duplicate webhook/callback with same idempotency key must not double-credit
    $tx2 = $service->creditAndReserveForBooking(
        $user->id,
        $booking,
        2000,
        'stripe',
        'pi_test_123',
        null,
        'init_pay:test:pi_test_123'
    );

    expect($tx1->id)->toBe($tx2->id);

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(0);
    expect($wallet->reserved_minor)->toBe(2000);
    expect($wallet->total_minor)->toBe(2000);

    $booking->refresh();
    expect($booking->initial_payment_paid_minor)->toBe(2000);
    expect($booking->wallet_allocated_minor)->toBe(2000);
    expect($booking->initial_payment_status)->toBe('allocated');
});

test('releaseBookingReservation releases reserved funds back to available balance', function () {
    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-TEST-0002',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900002',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    $service = app(CustomerWalletService::class);
    $service->creditAndReserveForBooking($user->id, $booking, 2000, 'paypal', 'pp_order_1');

    $booking->refresh();
    $releaseTx = $service->releaseBookingReservation($booking, 'Customer cancelled');
    expect($releaseTx)->not->toBeNull();

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(2000);
    expect($wallet->reserved_minor)->toBe(0);
    expect($wallet->total_minor)->toBe(2000);

    $booking->refresh();
    expect($booking->wallet_allocated_minor)->toBe(0);
    expect($booking->initial_payment_status)->toBe('refunded');
});

test('adminAdjustWallet credits and debits available balance safely', function () {
    $user = User::factory()->create();
    $service = app(CustomerWalletService::class);

    $service->adminAdjustWallet($user->id, 5000, 1, 'Goodwill credit');
    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(5000);

    $service->adminAdjustWallet($user->id, -1500, 1, 'Fee correction');
    $wallet->refresh();
    expect($wallet->available_minor)->toBe(3500);

    expect(fn () => $service->adminAdjustWallet($user->id, -5000, 1, 'Over-debit'))
        ->toThrow(InvalidArgumentException::class);
});

test('authenticated customer can view my-wallet page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('customer.wallet'))
        ->assertOk()
        ->assertSee('My Wallet');
});

test('my-wallet data endpoint returns only authenticated customer wallet and transactions', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $service = app(CustomerWalletService::class);
    $txA = $service->adminAdjustWallet($userA->id, 2500, 1, 'Credit A');
    $txB = $service->adminAdjustWallet($userB->id, 5000, 1, 'Credit B');

    $this->actingAs($userA)
        ->getJson(route('customer.wallet.data'))
        ->assertOk()
        ->assertJsonPath('wallet.available_minor', 2500)
        ->assertJsonCount(1, 'transactions');

    // Customer A cannot view Customer B's transaction details
    $this->actingAs($userA)
        ->getJson(route('customer.wallet.transaction', $txB))
        ->assertForbidden();

    // Customer A can view their own transaction details
    $this->actingAs($userA)
        ->getJson(route('customer.wallet.transaction', $txA))
        ->assertOk()
        ->assertJsonPath('transaction.id', $txA->id);
});

test('cancelling booking before store assignment releases initial payment to customer available wallet', function () {
    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-CANCEL-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900003',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
        'store_id' => null,
    ]);

    app(CustomerWalletService::class)->creditAndReserveForBooking($user->id, $booking, 2000, 'stripe', 'pi_cancel_1');

    app(\App\Services\BookingCancellationService::class)->cancelByCustomer(
        $booking->fresh(),
        $user->id,
        'Changed my mind'
    );

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(2000);
    expect($wallet->reserved_minor)->toBe(0);
    expect($wallet->total_minor)->toBe(2000);

    $booking->refresh();
    expect($booking->booking_status)->toBe(Booking::STATUS_CANCELLED);
    expect($booking->wallet_allocated_minor)->toBe(0);
    expect($booking->initial_payment_status)->toBe('refunded');
});

test('wallet reuse: enough and excess available balance reserves only required amount without online payment', function () {
    Setting::set(CustomerWalletService::SETTING_ENABLED, '1');
    Setting::set(CustomerWalletService::SETTING_AMOUNT_MINOR, '2000');

    $user = User::factory()->create();
    $service = app(CustomerWalletService::class);
    $service->adminAdjustWallet($user->id, 5000, 1, 'Existing available balance'); // £50

    $breakdown = $service->calculateCheckoutBreakdown(10000, $user->id);
    expect($breakdown['required_minor'])->toBe(2000);
    expect($breakdown['available_minor'])->toBe(5000);
    expect($breakdown['wallet_used_minor'])->toBe(2000);
    expect($breakdown['additional_payment_minor'])->toBe(0);
    expect($breakdown['remaining_available_minor'])->toBe(3000);
    expect($breakdown['remaining_booking_payable_minor'])->toBe(8000);

    $booking = Booking::create([
        'reference' => 'LND-REUSE-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900004',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    $service->reserveFromAvailableForBooking($user->id, $booking, 2000);

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(3000);
    expect($wallet->reserved_minor)->toBe(2000);
    expect($wallet->total_minor)->toBe(5000);
});

test('wallet reuse: partial available balance (£8) requires only £12 online and reserves full £20', function () {
    Setting::set(CustomerWalletService::SETTING_ENABLED, '1');
    Setting::set(CustomerWalletService::SETTING_AMOUNT_MINOR, '2000');

    $user = User::factory()->create();
    $service = app(CustomerWalletService::class);
    $service->adminAdjustWallet($user->id, 800, 1, 'Partial available balance'); // £8

    $breakdown = $service->calculateCheckoutBreakdown(10000, $user->id);
    expect($breakdown['required_minor'])->toBe(2000);
    expect($breakdown['available_minor'])->toBe(800);
    expect($breakdown['wallet_used_minor'])->toBe(800);
    expect($breakdown['additional_payment_minor'])->toBe(1200);
    expect($breakdown['remaining_booking_payable_minor'])->toBe(8000);

    $booking = Booking::create([
        'reference' => 'LND-PARTIAL-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900005',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    // Customer pays only the £12 difference online; service combines £8 + £12 = £20 reserved
    $service->creditAndReserveForBooking($user->id, $booking, 1200, 'stripe', 'pi_partial_1200');

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(0);
    expect($wallet->reserved_minor)->toBe(2000);
    expect($wallet->total_minor)->toBe(2000);

    $booking->refresh();
    expect($booking->initial_payment_paid_minor)->toBe(2000);
    expect($booking->wallet_allocated_minor)->toBe(2000);
});

test('admin releaseBookingReservation is idempotent and does not release active bookings', function () {
    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-ADM-REL-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900006',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'booking_status' => Booking::STATUS_CANCELLED,
        'payment_status' => 'pending',
    ]);

    $service = app(CustomerWalletService::class);
    $service->creditAndReserveForBooking($user->id, $booking, 2000, 'stripe', 'pi_adm_rel_1');

    // First release
    $tx1 = $service->releaseBookingReservation($booking->fresh(), 'Admin release: Customer cancelled');
    expect($tx1)->not->toBeNull();

    // Second release attempt must not double-release
    $tx2 = $service->releaseBookingReservation($booking->fresh(), 'Admin release: Duplicate');
    expect($tx2)->toBeNull();

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(2000);
    expect($wallet->reserved_minor)->toBe(0);
    expect($wallet->total_minor)->toBe(2000);
});

test('booking finalization OTP setting defaults to enabled and can be toggled', function () {
    expect(\Modules\Admin\App\Http\Controllers\BookingOtpSettingController::isOtpRequired())->toBeTrue();
    expect(app(\App\Services\CollectionPaymentService::class)->isFinalizationOtpRequired())->toBeTrue();

    Setting::set(\Modules\Admin\App\Http\Controllers\BookingOtpSettingController::SETTING_KEY, '0');
    expect(\Modules\Admin\App\Http\Controllers\BookingOtpSettingController::isOtpRequired())->toBeFalse();
    expect(app(\App\Services\CollectionPaymentService::class)->isFinalizationOtpRequired())->toBeFalse();
});

test('booking pickup photos model and relationship work on private local disk', function () {
    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-PHOTO-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900009',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 5000,
        'final_amount_minor' => 5000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    \App\Models\BookingPickupPhoto::create([
        'booking_id' => $booking->id,
        'delivery_person_id' => 1,
        'disk' => 'local',
        'path' => 'pickup-photos/' . $booking->id . '/sample.jpg',
        'original_filename' => 'sample.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 12345,
        'note' => '2 bags collected',
    ]);

    expect($booking->pickupPhotos()->count())->toBe(1);
    expect($booking->pickupPhotos()->first()->note)->toBe('2 bags collected');
});

test('cancellation fine stage 1 settles from reserved wallet and releases remainder', function () {
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_ENABLED, '1');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE1_MINOR, '1000'); // GBP 10.00
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE2_MINOR, '2000'); // GBP 20.00

    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-FINE-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900010',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'assigned_store_id' => 1,
        'booking_status' => Booking::STATUS_STORE_ASSIGNED,
        'payment_status' => 'pending',
    ]);

    app(CustomerWalletService::class)->creditAndReserveForBooking($user->id, $booking, 2000, 'stripe', 'pi_fine_1');

    app(\App\Services\BookingCancellationService::class)->cancelByCustomer(
        $booking->fresh(),
        $user->id,
        'Change of Plans'
    );

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(1000); // GBP 10.00 released
    expect($wallet->reserved_minor)->toBe(0);
    expect($wallet->total_minor)->toBe(1000);     // GBP 10.00 retained as fine

    $req = \App\Models\CustomerCancellationRequest::where('booking_id', $booking->id)->firstOrFail();
    expect($req->fine_stage)->toBe(\App\Models\CustomerCancellationRequest::STAGE_AFTER_STORE);
    expect($req->fine_applied_minor)->toBe(1000);
    expect($req->wallet_released_minor)->toBe(1000);
});

test('cancellation fine stage 2 takes priority when collection delivery person was assigned', function () {
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_ENABLED, '1');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE1_MINOR, '1000');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE2_MINOR, '2000');

    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-FINE-0002',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900011',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'assigned_store_id' => 1,
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'payment_status' => 'pending',
    ]);

    $preview = app(\App\Services\CustomerCancellationFineService::class)->previewFine($booking);
    expect($preview['fine_stage'])->toBe(\App\Models\CustomerCancellationRequest::STAGE_AFTER_COLLECTION);
    expect($preview['applicable_fine_minor'])->toBe(2000);
});

test('stage 2 zero fine does not fall back to stage 1 fine', function () {
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_ENABLED, '1');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE1_MINOR, '500'); // GBP 5.00
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE2_MINOR, '0');   // GBP 0.00

    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-FINE-0003',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900012',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'assigned_store_id' => 1,
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'payment_status' => 'pending',
    ]);

    $preview = app(\App\Services\CustomerCancellationFineService::class)->previewFine($booking);
    expect($preview['fine_stage'])->toBe(\App\Models\CustomerCancellationRequest::STAGE_AFTER_COLLECTION);
    expect($preview['fine_configured_minor'])->toBe(0);
    expect($preview['applicable_fine_minor'])->toBe(0);
});

test('automatic customer cancellation at stage 2 before pickup deducts fine and releases remainder', function () {
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_ENABLED, '1');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE1_MINOR, '1000');
    Setting::set(\App\Services\CustomerCancellationFineService::SETTING_STAGE2_MINOR, '200'); // GBP 2.00

    $user = User::factory()->create();
    $booking = Booking::create([
        'reference' => 'LND-AUTO-S2-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900013',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'initial_payment_required_minor' => 2000,
        'assigned_store_id' => 1,
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'payment_status' => 'pending',
    ]);

    app(CustomerWalletService::class)->creditAndReserveForBooking($user->id, $booking, 2000, 'stripe', 'pi_auto_s2');

    app(\App\Services\BookingCancellationService::class)->cancelByCustomer(
        $booking->fresh(),
        $user->id,
        'Change of Plans'
    );

    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(1800); // GBP 18.00 returned
    expect($wallet->reserved_minor)->toBe(0);
    expect($wallet->total_minor)->toBe(1800);

    // After physical pickup, automatic cancellation is blocked
    $pickedUpBooking = Booking::create([
        'reference' => 'LND-AUTO-BLOCK-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900014',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'booking_status' => Booking::STATUS_DELIVERY_MAN_PICKED_UP,
        'collection_picked_up_at' => now(),
        'payment_status' => 'pending',
    ]);

    $eligibility = app(\App\Services\BookingCancellationService::class)->canCustomerCancel($pickedUpBooking);
    expect($eligibility['allowed'])->toBeFalse();
    expect($eligibility['code'])->toBe('operational_stage_started');
});

test('delivery and no-show fine service supports 4 independent fines, idempotent approval, and rejection', function () {
    Setting::set(\App\Services\DeliveryNoShowFineService::SETTING_ENABLED, '1');
    Setting::set(\App\Services\DeliveryNoShowFineService::SETTING_DP_COLLECTION_MINOR, '500');
    Setting::set(\App\Services\DeliveryNoShowFineService::SETTING_DP_FINAL_DELIVERY_MINOR, '800');
    Setting::set(\App\Services\DeliveryNoShowFineService::SETTING_CUST_MISSED_COLLECTION_MINOR, '300');
    Setting::set(\App\Services\DeliveryNoShowFineService::SETTING_CUST_MISSED_FINAL_DELIVERY_MINOR, '400');

    $user = User::factory()->create();
    app(CustomerWalletService::class)->adminAdjustWallet($user->id, 1000, 1, 'Initial available');

    $booking = Booking::create([
        'reference' => 'LND-OP-FINE-0001',
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '+447700900015',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'final_amount_minor' => 10000,
        'booking_status' => Booking::STATUS_CONFIRMED,
        'payment_status' => 'pending',
    ]);

    $fineService = app(\App\Services\DeliveryNoShowFineService::class);
    $inc = $fineService->recordIncident([
        'booking_id' => $booking->id,
        'user_id' => $user->id,
        'job_type' => \App\Models\OperationalFineIncident::JOB_COLLECTION,
        'fine_type' => \App\Models\OperationalFineIncident::FINE_CUST_MISSED_COLLECTION,
        'responsible_party' => \App\Models\OperationalFineIncident::PARTY_CUSTOMER,
        'reason' => 'Customer unavailable after 10 min wait',
        'waited_minutes' => 10,
        'contact_attempts_count' => 2,
    ]);

    $approved = $fineService->approveAndSettle($inc, 1, 'Verified evidence', true);
    expect($approved->status)->toBe(\App\Models\OperationalFineIncident::STATUS_APPLIED);
    expect($approved->collected_minor)->toBe(300);

    // Duplicate approval must be idempotent
    $fineService->approveAndSettle($approved, 1, 'Duplicate', true);
    $wallet = CustomerWallet::where('user_id', $user->id)->firstOrFail();
    expect($wallet->available_minor)->toBe(700);

    // Rejected incident incurs 0 fine
    $inc2 = $fineService->recordIncident([
        'booking_id' => $booking->id,
        'delivery_person_id' => 1,
        'job_type' => \App\Models\OperationalFineIncident::JOB_FINAL_DELIVERY,
        'fine_type' => \App\Models\OperationalFineIncident::FINE_DP_FINAL_DELIVERY,
        'responsible_party' => \App\Models\OperationalFineIncident::PARTY_DELIVERY_PERSON,
        'reason' => 'Traffic delay',
    ]);
    $rejected = $fineService->rejectIncident($inc2, 1, 'Valid operational excuse');
    expect($rejected->status)->toBe(\App\Models\OperationalFineIncident::STATUS_REJECTED);
    expect($rejected->assessed_minor)->toBe(0);

    // Customer Missed Final Delivery Fine is prohibited
    $inc3 = $fineService->recordIncident([
        'booking_id' => $booking->id,
        'user_id' => $user->id,
        'job_type' => \App\Models\OperationalFineIncident::JOB_FINAL_DELIVERY,
        'fine_type' => \App\Models\OperationalFineIncident::FINE_CUST_MISSED_FINAL_DELIVERY,
        'responsible_party' => \App\Models\OperationalFineIncident::PARTY_CUSTOMER,
        'reason' => 'Customer unavailable at final delivery',
    ]);
    expect($inc3->assessed_minor)->toBe(0);
    expect(fn () => $fineService->approveAndSettle($inc3, 1, 'Attempted fine', true))
        ->toThrow(\InvalidArgumentException::class);
});
