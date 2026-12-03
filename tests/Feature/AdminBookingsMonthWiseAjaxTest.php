<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'view-bookings', 'guard_name' => 'admin']);
    Permission::firstOrCreate(['name' => 'manage-bookings', 'guard_name' => 'admin']);
});

it('loads admin bookings for current month by default and supports ajax month switching and quick view', function () {
    $admin = Admin::create([
        'name' => 'Test Admin',
        'email' => 'admin' . random_int(100, 999) . '@example.com',
        'password' => bcrypt('Secret123!'),
    ]);
    $admin->givePermissionTo(['view-bookings', 'manage-bookings']);

    $tz = config('app.timezone', 'UTC');
    $now = now($tz);
    $prev = $now->copy()->startOfMonth()->subMonth();

    $bCurr = Booking::create([
        'reference' => 'LND-ADM-CURR',
        'customer_name' => 'Current Month Customer',
        'customer_email' => 'curr@example.com',
        'customer_phone' => '+447700900111',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '10 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => $now->toDateString()],
        'services_snapshot' => [['name' => 'Wash']],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_PROCESSING,
        'currency' => 'GBP',
        'estimated_amount_minor' => 2000,
        'final_amount_minor' => 2000,
    ]);

    $bPrev = new Booking([
        'reference' => 'LND-ADM-PREV',
        'customer_name' => 'Previous Month Customer',
        'customer_email' => 'prev@example.com',
        'customer_phone' => '+447700900222',
        'customer_type' => 'guest',
        'address_snapshot' => ['full_address' => '20 High St', 'postcode' => 'M1 2PF'],
        'schedule_snapshot' => ['collection_date' => $prev->toDateString()],
        'services_snapshot' => [['name' => 'Wash']],
        'contact_snapshot' => [],
        'payment_gateway' => 'cod',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_COMPLETED,
        'currency' => 'GBP',
        'estimated_amount_minor' => 3000,
        'final_amount_minor' => 3000,
    ]);
    $bPrev->created_at = $prev->copy()->startOfMonth()->addDays(2);
    $bPrev->updated_at = $bPrev->created_at;
    $bPrev->save();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.bookings.index'))
        ->assertOk()
        ->assertSee('LND-ADM-CURR')
        ->assertDontSee('LND-ADM-PREV');

    $ajaxRes = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.bookings.index', [
            'month' => $prev->month,
            'year' => $prev->year,
        ]), ['X-Requested-With' => 'XMLHttpRequest']);

    $ajaxRes->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('month', $prev->month)
        ->assertJsonPath('year', $prev->year);

    expect($ajaxRes->json('results_html'))->toContain('LND-ADM-PREV')->not->toContain('LND-ADM-CURR');

    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.bookings.quick-view', $bCurr))
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('reference', 'LND-ADM-CURR');
});
