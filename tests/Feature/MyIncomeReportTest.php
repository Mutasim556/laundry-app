<?php

use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\Store;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function makeIncomeReportAdmin(): Admin
{
    $admin = Admin::create([
        'name' => 'Finance Admin',
        'email' => 'finance-admin@example.com',
        'password' => bcrypt('Password123!'),
    ]);

    $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin']);
    $perm = Permission::firstOrCreate(['name' => 'view-reports', 'guard_name' => 'admin']);
    $role->givePermissionTo($perm);
    $admin->assignRole($role);

    return $admin;
}

it('blocks unauthorized access and renders My Income Report for authorized Admin', function () {
    $this->get(route('admin.reports.my-income'))->assertRedirect();

    $admin = makeIncomeReportAdmin();
    $this->actingAs($admin, 'admin')
        ->get(route('admin.reports.my-income'))
        ->assertOk()
        ->assertSee('My Income Report')
        ->assertSee('Recognized Revenue')
        ->assertSee('Payment Gateway Charges')
        ->assertSee('Contribution After Recorded Costs')
        ->assertSee('miStoreDetailModal')
        ->assertSee('In-House Store Income')
        ->assertSee('Vendor Store Income');
});

it('separates In-House vs Vendor Store income accurately via AJAX and exports CSV', function () {
    $admin = makeIncomeReportAdmin();

    $inHouse = Store::create([
        'name' => 'Fresh Go Central (In-House)',
        'slug' => 'fresh-go-central-in-house',
        'store_code' => 'FG-IH-01',
        'phone' => '07700900111',
        'ownership_type' => 'in_house',
        'status' => 'active',
    ]);

    $vendor = Store::create([
        'name' => 'Partner Cleaners (Vendor)',
        'slug' => 'partner-cleaners-vendor',
        'store_code' => 'FG-VN-01',
        'phone' => '07700900222',
        'ownership_type' => 'vendor',
        'status' => 'active',
    ]);

    $ihBooking = new Booking();
    $ihBooking->forceFill([
        'reference' => 'BKG-IH-100',
        'customer_name' => 'Test Customer 1',
        'customer_email' => 'cust1@example.com',
        'customer_phone' => '07700900888',
        'address_snapshot' => ['postcode' => 'SW1A 1AA'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Wash & Fold']],
        'assigned_store_id' => $inHouse->id,
        'store_ownership_snapshot' => 'in_house',
        'currency' => 'GBP',
        'final_amount_minor' => 5000,
    ])->save();

    $vnBooking = new Booking();
    $vnBooking->forceFill([
        'reference' => 'BKG-VN-200',
        'customer_name' => 'Test Customer 2',
        'customer_email' => 'cust2@example.com',
        'customer_phone' => '07700900999',
        'address_snapshot' => ['postcode' => 'E1 1AA'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [['name' => 'Dry Cleaning']],
        'assigned_store_id' => $vendor->id,
        'store_ownership_snapshot' => 'vendor',
        'currency' => 'GBP',
        'final_amount_minor' => 10000,
    ])->save();

    \Illuminate\Support\Facades\DB::table('booking_store_earnings')->insert([
        [
            'booking_id' => $ihBooking->id,
            'store_id' => $inHouse->id,
            'currency' => 'GBP',
            'net_store_earnings_minor' => 1000, // Should NOT be deducted for In-House
            'snapshot_hash' => hash('sha256', 'ih-1'),
            'finalized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'booking_id' => $vnBooking->id,
            'store_id' => $vendor->id,
            'currency' => 'GBP',
            'net_store_earnings_minor' => 7000, // Vendor gets 70.00, Fresh Go gets 30.00
            'snapshot_hash' => hash('sha256', 'vn-2'),
            'finalized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $res = $this->actingAs($admin, 'admin')
        ->getJson(route('admin.reports.my-income', ['currency' => 'GBP', 'basis' => 'earned']))
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($res->json('report.in_house.contribution_minor'))->toBe(5000)
        ->and($res->json('report.in_house.store_share_minor'))->toBe(0)
        ->and($res->json('report.vendor.contribution_minor'))->toBe(3000)
        ->and($res->json('report.vendor.store_share_minor'))->toBe(7000)
        ->and($res->json('report.summary.net_business_income_minor'))->toBe(8000);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.reports.my-income.export', ['currency' => 'GBP']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    // Store detail drilldown endpoint
    $this->actingAs($admin, 'admin')
        ->getJson(route('admin.reports.my-income.store-detail', ['store' => $vendor->id, 'currency' => 'GBP']))
        ->assertOk()
        ->assertJson(['success' => true])
        ->assertJsonPath('detail.store.store_id', $vendor->id);

    // Daily, Monthly, Yearly period endpoints & full summary keys
    foreach (['daily', 'monthly', 'yearly'] as $periodType) {
        $periodRes = $this->actingAs($admin, 'admin')
            ->getJson(route('admin.reports.my-income', ['period_type' => $periodType, 'currency' => 'GBP']))
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('report.period.type', $periodType);

        expect($periodRes->json('report.booking_summary.created_count'))->toBe(2)
            ->and($periodRes->json('report.reconciliation.math_matches'))->toBeTrue()
            ->and($periodRes->json('report.payments_summary'))->toHaveKeys(['stripe_formatted', 'paypal_formatted', 'cod_verified_formatted'])
            ->and($periodRes->json('report.delivery_person_summary'))->toHaveKeys(['collection_earnings_formatted', 'final_delivery_earnings_formatted', 'settled_payouts_formatted'])
            ->and($periodRes->json('report.store_payouts_summary'))->toHaveKeys(['vendor_share_earned_formatted', 'settled_payouts_formatted']);
    }
});
