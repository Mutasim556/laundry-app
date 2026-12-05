<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Services\DeliveryLogisticsService;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\Store;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('resolves per-collection rate, per-delivery rate, explicit zero rate, and 50% fallback accurately', function () {
    $admin = Admin::create([
        'name' => 'Ops Admin',
        'email' => 'ops.admin@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);
    foreach (['view-bookings', 'manage-bookings'] as $perm) {
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']));
    }

    $store = Store::create([
        'name' => 'Central Store',
        'slug' => 'central-store',
        'store_code' => 'STR-001',
        'ownership_type' => 'my_store',
        'status' => 'active',
        'phone' => '02079460000',
        'address_line_1' => '10 Downing St',
        'city' => 'London',
        'postcode' => 'SW1A 1AA',
    ]);

    $booking = Booking::create([
        'reference' => 'LND-2026-990001',
        'customer_name' => 'Rate Test',
        'customer_email' => 'rate@example.com',
        'customer_phone' => '07123456789',
        'address_snapshot' => ['postcode' => 'SW1A 1AA'],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_STORE_ASSIGNED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'estimated_amount_minor' => 10000,
        'collection_delivery_fee_minor' => 4000, // £40.00 -> 50% fallback is £20.00 (2000)
    ]);

    $personWithRates = DeliveryPerson::create([
        'code' => 'DP-R01',
        'full_name' => 'Configured Person',
        'email' => 'dp.rates@example.com',
        'phone' => '07111111111',
        'date_of_birth' => '1990-01-01',
        'address_line_1' => '1 High St',
        'city' => 'London',
        'residential_postcode' => 'SW1A 1AA',
        'joining_date' => '2026-01-01',
        'work_status' => 'active',
        'availability_status' => 'available',
        'per_collection_rate_minor' => 1500, // £15.00
        'per_delivery_rate_minor' => 1800,   // £18.00
        'currency' => 'GBP',
    ]);

    $personZeroRate = DeliveryPerson::create([
        'code' => 'DP-R02',
        'full_name' => 'Zero Rate Person',
        'email' => 'dp.zero@example.com',
        'phone' => '07222222222',
        'date_of_birth' => '1990-01-01',
        'address_line_1' => '2 High St',
        'city' => 'London',
        'residential_postcode' => 'SW1A 1AA',
        'joining_date' => '2026-01-01',
        'work_status' => 'active',
        'availability_status' => 'available',
        'per_collection_rate_minor' => 0,
        'per_delivery_rate_minor' => 0,
        'currency' => 'GBP',
    ]);

    /** @var DeliveryLogisticsService $svc */
    $svc = app(DeliveryLogisticsService::class);

    // 1. Collection uses per_collection_rate_minor (£15.00)
    $colRes = $svc->resolveSuggestedRateForAssignment($booking, $personWithRates, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);
    expect($colRes['suggested_minor'])->toBe(1500)
        ->and($colRes['source'])->toBe('profile_collection_rate');

    // 2. Final Delivery uses per_delivery_rate_minor (£18.00)
    $finRes = $svc->resolveSuggestedRateForAssignment($booking, $personWithRates, DeliveryAssignment::TYPE_FINAL_DELIVERY);
    expect($finRes['suggested_minor'])->toBe(1800)
        ->and($finRes['source'])->toBe('profile_delivery_rate');

    // 3. Unconfigured (DB default 0) falls back to 50% (£20.00)
    $zeroCol = $svc->resolveSuggestedRateForAssignment($booking, $personZeroRate, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);
    $nullFin = $svc->resolveSuggestedRateForAssignment($booking, $personZeroRate, DeliveryAssignment::TYPE_FINAL_DELIVERY);
    expect($zeroCol['suggested_minor'])->toBe(2000)
        ->and($zeroCol['source'])->toBe('fallback_50_pct')
        ->and($nullFin['suggested_minor'])->toBe(2000)
        ->and($nullFin['source'])->toBe('fallback_50_pct');

    // 4. AJAX search endpoint returns suggested_rate_minor per assignment_type
    $searchCol = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.bookings.couriers.search', ['booking' => $booking->id, 'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION, 'q' => 'Configured']))
        ->assertOk();
    expect($searchCol->json('results.0.suggested_rate_minor'))->toBe(1500)
        ->and($searchCol->json('results.0.rate_source'))->toBe('profile_collection_rate');

    $searchFin = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.bookings.couriers.search', ['booking' => $booking->id, 'assignment_type' => DeliveryAssignment::TYPE_FINAL_DELIVERY, 'q' => 'Configured']))
        ->assertOk();
    expect($searchFin->json('results.0.suggested_rate_minor'))->toBe(1800)
        ->and($searchFin->json('results.0.rate_source'))->toBe('profile_delivery_rate');
});
