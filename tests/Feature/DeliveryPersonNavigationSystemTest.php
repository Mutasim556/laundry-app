<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\Setting;
use Modules\Admin\Models\Store;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'manage-settings', 'guard_name' => 'admin']);
});

it('allows admin to view and update delivery person navigation settings via ajax', function () {
    $admin = Admin::create([
        'name' => 'Nav Admin',
        'email' => 'navadmin' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['manage-settings']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.dp-navigation'))
        ->assertOk()
        ->assertSee('Delivery Person Navigation Settings');

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.settings.dp-navigation.update'), ['mode' => 'both'])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('mode', 'both');

    expect(Setting::where('key', 'delivery_person_navigation_mode')->value('value'))->toBe('both');
});

it('proxies osrm driving route only for assigned delivery person', function () {
    Http::fake([
        '*' => Http::response([
            'routes' => [[
                'distance' => 2450.5,
                'duration' => 360.0,
                'geometry' => ['type' => 'LineString', 'coordinates' => [[-2.24, 53.48], [-2.23, 53.47]]],
            ]],
        ], 200),
    ]);

    $store = Store::forceCreate([
        'name' => 'Nav Store',
        'slug' => 'nav-store-' . random_int(1000, 9999),
        'store_code' => 'STR-' . random_int(1000, 9999),
        'email' => 'navstore' . random_int(100, 999) . '@example.com',
        'phone_country_code' => '+44',
        'phone' => '1614960000',
        'address_line_1' => '10 Deansgate',
        'city' => 'Manchester',
        'postcode' => 'M1 2PF',
        'country_code' => 'GB',
        'latitude' => 53.4774,
        'longitude' => -2.2309,
        'status' => 'active',
        'commission_type' => 'percentage',
        'commission_rate' => 20.00,
    ]);

    $dp = DeliveryPerson::create([
        'code' => 'DP-' . random_int(1000, 9999),
        'full_name' => 'Nav Rider',
        'date_of_birth' => '1990-01-01',
        'email' => 'navdp' . random_int(100, 999) . '@example.com',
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

    $otherDp = DeliveryPerson::create([
        'code' => 'DP-' . random_int(1000, 9999),
        'full_name' => 'Other Rider',
        'date_of_birth' => '1990-01-01',
        'email' => 'otherdp' . random_int(100, 999) . '@example.com',
        'phone_country_code' => '+44',
        'phone' => '07700754321',
        'phone_normalized' => '+447700754321',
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
        'reference' => 'LND-NAV-' . random_int(100000, 999999),
        'customer_name' => 'Nav Customer',
        'customer_email' => 'navcust@example.com',
        'customer_phone' => '+447700900111',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '10 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Wash']],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'estimated_amount_minor' => 2500,
        'final_amount_minor' => 2500,
    ]);

    DeliveryAssignment::create([
        'assignment_reference' => 'ASG-' . random_int(10000, 99999),
        'booking_id' => $booking->id,
        'delivery_person_id' => $dp->id,
        'assignment_type' => 'customer_collection',
        'pickup_location' => '10 High St',
        'destination_location' => 'Nav Store',
        'status' => 'assigned',
    ]);

    $this->actingAs($otherDp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.navigation.route', $booking), [
            'origin_lat' => 53.4808,
            'origin_lng' => -2.2426,
        ])
        ->assertForbidden();

    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.navigation.route', $booking), [
            'origin_lat' => 53.4808,
            'origin_lng' => -2.2426,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('distance_meters', 2450.5);
});

it('disables navigation endpoints and omits store navigation partial when mode is disabled', function () {
    $admin = Admin::create([
        'name' => 'Nav Admin',
        'email' => 'navadmin' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['manage-settings']);

    $dp = DeliveryPerson::create([
        'code' => 'DP-' . random_int(100, 999),
        'full_name' => 'Nav DP',
        'date_of_birth' => '1990-01-01',
        'email' => 'navdp' . random_int(100, 999) . '@example.com',
        'phone_country_code' => '+44',
        'phone' => '07700754322',
        'phone_normalized' => '+447700754322',
        'address_line_1' => '10 High St',
        'city' => 'Manchester',
        'residential_postcode' => 'M1 2PF',
        'work_status' => 'active',
        'availability_status' => 'available',
        'currency' => 'GBP',
        'portal_access_enabled' => true,
        'password' => 'Driver2026',
    ]);
    $store = Store::create([
        'name' => 'Nav Store',
        'slug' => 'nav-store-' . random_int(100, 999),
        'phone' => '01610000001',
        'email' => 'navstore' . random_int(100, 999) . '@example.com',
        'address_line_1' => '1 Store St',
        'city' => 'Manchester',
        'postcode' => 'M1 2PF',
        'country_code' => 'GB',
        'latitude' => 53.483959,
        'longitude' => -2.244644,
        'status' => 'active',
        'commission_type' => 'percentage',
        'commission_rate' => 20.00,
    ]);
    $booking = Booking::forceCreate([
        'reference' => 'LND-NAV-' . random_int(100000, 999999),
        'customer_name' => 'Nav Customer',
        'customer_email' => 'navcust@example.com',
        'customer_phone' => '+447700900111',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '10 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Wash']],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
    ]);

    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.settings.dp-navigation.update'), [
            'mode' => 'disabled',
        ])
        ->assertOk()
        ->assertJsonPath('mode', 'disabled');

    $this->assertDatabaseHas('settings', [
        'key' => 'delivery_person_navigation_mode',
        'value' => 'disabled',
    ]);

    $this->actingAs($dp, 'delivery_person')
        ->postJson(route('delivery-person.bookings.navigation.route', $booking), [
            'origin_lat' => 53.4808,
            'origin_lng' => -2.2426,
        ])
        ->assertForbidden()
        ->assertJsonPath('status', 'error');

    $html = view('delivery-person-portal.bookings.partials.store-navigation', [
        'booking' => $booking,
        'navMode' => 'disabled',
    ])->render();

    expect($html)->not->toContain('Store Location &amp; Navigation')
        ->and($html)->not->toContain('Store Location & Navigation')
        ->and($html)->not->toContain('leaflet');
});
