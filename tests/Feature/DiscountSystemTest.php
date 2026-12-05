<?php

use App\Models\Booking;
use App\Models\BookingOperationalItem;
use App\Models\Discount;
use App\Models\DiscountTarget;
use App\Services\CurrencyService;
use App\Services\DiscountPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\Item;
use Modules\Admin\Models\ItemCategory;
use Modules\Admin\Models\Service;
use Modules\Admin\Models\Unit;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function makeDiscountAdmin(): Admin
{
    $admin = Admin::create([
        'name' => 'Discount Admin',
        'email' => 'disc.admin@example.com',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    foreach (['view-services', 'create-services', 'edit-services', 'delete-services'] as $perm) {
        $p = Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
        $admin->givePermissionTo($p);
    }

    return $admin;
}

it('manages discounts CRUD, scheduling, conflict policy, archiving, and operational booking snapshots', function () {
    $admin = makeDiscountAdmin();

    $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
    $cat = ItemCategory::create(['name' => 'Winter Clothes', 'slug' => 'winter-clothes', 'is_active' => true]);
    $item = Item::create(['item_category_id' => $cat->id, 'name' => 'Jacket', 'slug' => 'jacket', 'is_active' => true]);
    $service = Service::create([
        'unit_id' => $unit->id,
        'item_category_id' => $cat->id,
        'item_id' => $item->id,
        'name' => 'Dry Clean Jacket',
        'slug' => 'dry-clean-jacket',
        'price' => 20.00,
        'is_active' => true,
    ]);

    // 1. Admin Dashboard & Create Percentage Discount targeting Category + Item (no double apply)
    $this->actingAs($admin, 'admin')
        ->get(route('admin.services.discounts.index'))
        ->assertOk()
        ->assertSee('Discounts &amp; Promotions', false)
        ->assertDontSee('Funding Responsibility');

    $createRes = $this->actingAs($admin, 'admin')
        ->postJson(route('admin.services.discounts.store'), [
            'name' => 'Winter 20% Off',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'currency' => 'GBP',
            'funding_type' => 'vendor', // Must be ignored; always forced to fresh_go
            'is_active' => true,
            'targets' => [
                ['target_type' => 'category', 'selection_mode' => 'single', 'target_ids' => [$cat->id]],
                ['target_type' => 'item', 'selection_mode' => 'single', 'target_ids' => [$item->id]],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('discount.effective_status', 'active');

    $disc20Id = $createRes->json('discount.id');

    // 2. Create Fixed All-Services Discount (£3.00 per_line) - lower than 20% of £20 (£4.00), so £4.00 must win
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.services.discounts.store'), [
            'name' => 'All Services £3 Off',
            'discount_type' => 'fixed',
            'discount_value' => 3.00,
            'fixed_scope' => 'per_line',
            'currency' => 'GBP',
            'is_active' => true,
            'targets' => [
                ['target_type' => 'service', 'selection_mode' => 'all', 'target_ids' => []],
            ],
        ])
        ->assertCreated();

    // 3. Scheduled & Expired promotions must NOT apply
    $scheduled = Discount::create([
        'name' => 'Future 50%',
        'discount_type' => 'percentage',
        'discount_value' => 50,
        'currency' => 'GBP',
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(5),
        'is_active' => true,
    ]);
    DiscountTarget::create(['discount_id' => $scheduled->id, 'target_type' => 'service', 'selection_mode' => 'all']);
    expect($scheduled->effectiveStatus())->toBe(Discount::STATUS_SCHEDULED);

    $expired = Discount::create([
        'name' => 'Old 90%',
        'discount_type' => 'percentage',
        'discount_value' => 90,
        'currency' => 'GBP',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDay(),
        'is_active' => true,
    ]);
    DiscountTarget::create(['discount_id' => $expired->id, 'target_type' => 'service', 'selection_mode' => 'all']);
    expect($expired->effectiveStatus())->toBe(Discount::STATUS_EXPIRED);

    // 4. Customer Service Badge shows 20% OFF (£20 -> £16)
    $discSvc = app(DiscountPricingService::class);
    $badge = $discSvc->evaluateServiceBadge($service, 'GBP');
    expect($badge)->not->toBeNull()
        ->and($badge['discount_id'])->toBe($disc20Id)
        ->and($badge['discount_amount_minor'])->toBe(400)
        ->and($badge['discounted_price_minor'])->toBe(1600);

    // 5. Preview endpoint works without saving
    $this->actingAs($admin, 'admin')
        ->postJson(route('admin.services.discounts.preview'), [
            'service_id' => $service->id,
            'quantity' => 2,
            'discount_type' => 'percentage',
            'discount_value' => 25,
            'currency' => 'GBP',
        ])
        ->assertOk()
        ->assertJsonPath('preview.savings_minor', 1000)
        ->assertJsonPath('preview.final_total_minor', 3000);

    // 6. Operational Booking recalculation applies highest discount & snapshots it
    $booking = Booking::create([
        'reference' => 'LND-2026-880001',
        'customer_name' => 'Test Customer',
        'customer_email' => 'cust@example.com',
        'customer_phone' => '07123456789',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_PROCESSING,
        'currency' => 'GBP',
        'estimated_amount_minor' => 2000,
        'service_fee_minor' => 0,
        'collection_delivery_fee_minor' => 0,
        'tip_amount_minor' => 0,
        'tax_minor' => 0,
        'discount_minor' => 400,
        'discount_id' => $disc20Id,
        'confirmed_at' => now(),
    ]);

    BookingOperationalItem::create([
        'booking_id' => $booking->id,
        'item_category_id' => $cat->id,
        'service_id' => $service->id,
        'item_id' => $item->id,
        'service_name' => $service->name,
        'category_name' => $cat->name,
        'item_name' => $item->name,
        'pricing_mode' => 'item',
        'unit_name' => 'pc',
        'quantity' => 1,
        'catalog_unit_price_minor' => 2000,
        'actual_unit_price_minor' => 2000,
        'line_total_minor' => 2000,
    ]);

    $summary = $booking->recalculateOperationalTotals(app(CurrencyService::class));
    $booking->refresh();
    expect($summary['discount_minor'])->toBe(400)
        ->and($booking->final_amount_minor)->toBe(1600)
        ->and($booking->discount_id)->toBe($disc20Id)
        ->and(Discount::find($disc20Id)?->funding_type)->toBe('fresh_go');

    // 7. Deleting a USED discount archives (soft-deletes) it; deleting UNUSED hard-deletes it
    $this->actingAs($admin, 'admin')
        ->deleteJson(route('admin.services.discounts.destroy', $disc20Id))
        ->assertOk()
        ->assertJson(['success' => true, 'archived' => true]);

    expect(Discount::withTrashed()->find($disc20Id)?->trashed())->toBeTrue();

    $this->actingAs($admin, 'admin')
        ->deleteJson(route('admin.services.discounts.destroy', $scheduled->id))
        ->assertOk()
        ->assertJson(['success' => true, 'archived' => false]);

    expect(Discount::withTrashed()->find($scheduled->id))->toBeNull();

    // 8. Confirmed booking preserves historical discount snapshot even after expiry and ignores new promotions
    $promoOld = Discount::create([
        'name' => 'Confirmed £50 Off',
        'discount_type' => 'fixed',
        'discount_value' => 50.00,
        'fixed_scope' => 'per_line',
        'currency' => 'GBP',
        'starts_at' => now()->subDays(5),
        'ends_at' => now()->subDay(), // Already expired after booking confirmation
        'is_active' => true,
    ]);
    DiscountTarget::create(['discount_id' => $promoOld->id, 'target_type' => 'category', 'selection_mode' => 'single', 'target_id' => $cat->id]);

    $promoNew = Discount::create([
        'name' => 'Brand New 90% Off',
        'discount_type' => 'percentage',
        'discount_value' => 90,
        'currency' => 'GBP',
        'is_active' => true,
    ]);
    DiscountTarget::create(['discount_id' => $promoNew->id, 'target_type' => 'service', 'selection_mode' => 'all']);

    $histBooking = Booking::create([
        'reference' => 'LND-2026-880099',
        'customer_name' => 'Snapshot Customer',
        'customer_email' => 'snap@example.com',
        'customer_phone' => '07123456789',
        'address_snapshot' => [],
        'schedule_snapshot' => [],
        'services_snapshot' => [],
        'contact_snapshot' => [],
        'payment_gateway' => 'stripe',
        'payment_status' => 'pending',
        'booking_status' => Booking::STATUS_PROCESSING,
        'currency' => 'GBP',
        'estimated_amount_minor' => 55000,
        'service_fee_minor' => 0,
        'collection_delivery_fee_minor' => 0,
        'tip_amount_minor' => 0,
        'tax_minor' => 0,
        'discount_minor' => 5000,
        'discount_id' => $promoOld->id,
        'discount_snapshot' => [
            'currency' => 'GBP',
            'promotions' => [
                ['discount_id' => $promoOld->id, 'name' => 'Confirmed £50 Off', 'discount_type' => 'fixed', 'discount_value' => 50],
            ],
        ],
        'confirmed_at' => now()->subDays(2),
    ]);

    BookingOperationalItem::create([
        'booking_id' => $histBooking->id,
        'item_category_id' => $cat->id,
        'service_id' => $service->id,
        'item_id' => $item->id,
        'service_name' => $service->name,
        'category_name' => $cat->name,
        'item_name' => $item->name,
        'pricing_mode' => 'weight',
        'unit_name' => 'kg',
        'quantity' => 1,
        'weight_kg' => 10,
        'catalog_unit_price_minor' => 60000,
        'actual_unit_price_minor' => 60000,
        'line_total_minor' => 600000,
    ]);

    $histSummary = $histBooking->recalculateOperationalTotals(app(CurrencyService::class));
    $histBooking->refresh();
    expect($histSummary['discount_minor'])->toBe(5000)
        ->and($histBooking->final_amount_minor)->toBe(595000)
        ->and($histBooking->discount_id)->toBe($promoOld->id);
});
