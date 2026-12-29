<?php

use App\Models\Booking;
use App\Models\BookingOperationalItem;
use App\Models\StoreServicePrice;
use App\Services\StoreEarningsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Store;

uses(RefreshDatabase::class);

it('enforces 100% Fresh Go-funded discounts so Store payout is never reduced (Tests A-F)', function () {
    $store = Store::create([
        'name' => 'Contract Store',
        'slug' => 'contract-store-' . random_int(100, 999),
        'phone' => '01610000099',
        'email' => 'contractstore@example.com',
        'address_line_1' => '1 Store St',
        'city' => 'Manchester',
        'postcode' => 'M1 2PF',
        'country_code' => 'GB',
        'status' => 'active',
        'commission_type' => 'percentage',
        'commission_rate' => 20.00,
    ]);

    // Test A & B: Commission Based (20%), £220.00 (22000 minor), with £0 and £50 (5000 minor) Customer Discount
    $bookingB = Booking::forceCreate([
        'reference' => 'LND-DISC-B',
        'customer_name' => 'Cust B',
        'customer_email' => 'custb@example.com',
        'customer_phone' => '+447700900001',
        'customer_type' => 'guest',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [['name' => 'Wash & Iron']],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'paid',
        'booking_status' => Booking::STATUS_FINALIZED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'discount_minor' => 5000, // £50 Fresh Go discount
        'final_amount_minor' => 17000,
        'completed_operational_stages' => [Booking::STATUS_FINALIZED => ['completed_at' => now()->toIso8601String()]],
        'confirmed_at' => now(),
    ]);

    BookingOperationalItem::create([
        'booking_id' => $bookingB->id,
        'service_name' => 'Demo Express Shirt Care',
        'item_name' => 'Shirt',
        'pricing_mode' => 'weight',
        'weight_kg' => 1.00,
        'quantity' => 1,
        'catalog_unit_price_minor' => 22000,
        'actual_unit_price_minor' => 22000,
        'line_total_minor' => 22000,
        'pricing_status' => 'priced',
    ]);

    \Modules\Admin\App\Models\BookingStoreAssignment::create([
        'booking_id' => $bookingB->id,
        'store_id' => $store->id,
        'store_name_snapshot' => $store->name,
        'store_address_snapshot' => '1 Store St, Manchester',
        'status' => 'assigned',
        'is_current' => true,
        'assigned_at' => now(),
    ]);

    $earningB = app(StoreEarningsService::class)->getOrCreateSnapshotForBooking($bookingB);
    expect($earningB->eligible_service_amount_minor)->toBe(22000)
        ->and($earningB->commission_amount_minor)->toBe(4400)
        ->and($earningB->net_store_earnings_minor)->toBe(17600); // £176.00 unaffected by £50 discount

    // Test E: 100% Customer Discount (£220.00 discount on £220.00 service) -> Store still gets £176.00
    $bookingE = Booking::forceCreate([
        'reference' => 'LND-DISC-E',
        'customer_name' => 'Cust E',
        'customer_email' => 'custe@example.com',
        'customer_phone' => '+447700900002',
        'customer_type' => 'guest',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [['name' => 'Wash & Iron']],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'paid',
        'booking_status' => Booking::STATUS_FINALIZED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'discount_minor' => 22000, // 100% Fresh Go discount
        'final_amount_minor' => 0,
        'completed_operational_stages' => [Booking::STATUS_FINALIZED => ['completed_at' => now()->toIso8601String()]],
        'confirmed_at' => now(),
    ]);

    BookingOperationalItem::create([
        'booking_id' => $bookingE->id,
        'service_name' => 'Demo Express Shirt Care',
        'item_name' => 'Shirt',
        'pricing_mode' => 'weight',
        'weight_kg' => 1.00,
        'quantity' => 1,
        'catalog_unit_price_minor' => 22000,
        'actual_unit_price_minor' => 22000,
        'line_total_minor' => 22000,
        'pricing_status' => 'priced',
    ]);

    \Modules\Admin\App\Models\BookingStoreAssignment::create([
        'booking_id' => $bookingE->id,
        'store_id' => $store->id,
        'store_name_snapshot' => $store->name,
        'store_address_snapshot' => '1 Store St, Manchester',
        'status' => 'assigned',
        'is_current' => true,
        'assigned_at' => now(),
    ]);

    $earningE = app(StoreEarningsService::class)->getOrCreateSnapshotForBooking($bookingE);
    expect($earningE->net_store_earnings_minor)->toBe(17600);
});
