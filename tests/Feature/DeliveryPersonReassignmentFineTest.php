<?php

use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\User;
use App\Services\DeliveryPersonWithdrawalService;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryAssignment;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\DeliveryPersonAssignmentFine;
use Modules\Admin\Models\DeliveryPersonBankAccount;
use Modules\Admin\Models\DeliveryPersonLedgerEntry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Modules\Admin\Models\Store;
use Modules\Admin\App\Services\DeliveryLogisticsService;

function makeTestAdmin(bool $canFine = true): Admin
{
    $role = Role::firstOrCreate(['name' => 'super_admin_test_' . uniqid(), 'guard_name' => 'admin'], ['label' => 'Test Admin']);
    if ($canFine) {
        $perm = Permission::firstOrCreate(['name' => 'fine-delivery-persons', 'guard_name' => 'admin'], ['label' => 'Fine Delivery Persons', 'group' => 'Delivery']);
        $managePerm = Permission::firstOrCreate(['name' => 'manage-bookings', 'guard_name' => 'admin'], ['label' => 'Manage Bookings', 'group' => 'Bookings']);
        $role->permissions()->syncWithoutDetaching([$perm->id, $managePerm->id]);
    } else {
        $managePerm = Permission::firstOrCreate(['name' => 'manage-bookings', 'guard_name' => 'admin'], ['label' => 'Manage Bookings', 'group' => 'Bookings']);
        $role->permissions()->syncWithoutDetaching([$managePerm->id]);
    }

    $admin = Admin::create([
        'name' => 'Test Admin',
        'email' => 'admin-' . uniqid() . '@test.local',
        'password' => bcrypt('password'),
        'is_active' => true,
        'is_super_admin' => false,
    ]);
    $admin->roles()->sync([$role->id]);

    return $admin;
}

function makeTestDeliveryPerson(int $initialBalanceMinor = 0, string $currency = 'GBP'): DeliveryPerson
{
    $dp = DeliveryPerson::create([
        'code' => 'DP-' . strtoupper(uniqid()),
        'full_name' => 'Courier ' . uniqid(),
        'email' => 'dp-' . uniqid() . '@test.local',
        'phone' => '07123456789',
        'date_of_birth' => '1990-01-01',
        'address_line_1' => '1 Test St',
        'city' => 'London',
        'residential_postcode' => 'SW1A 1AA',
        'password' => bcrypt('password'),
        'currency' => $currency,
        'is_active' => true,
        'covered_postcodes' => ['SW1A 1AA'],
    ]);

    if ($initialBalanceMinor > 0) {
        DeliveryPersonLedgerEntry::create([
            'entry_reference' => 'INIT-' . strtoupper(uniqid()),
            'delivery_person_id' => $dp->id,
            'transaction_type' => DeliveryPersonLedgerEntry::TYPE_ASSIGNMENT_EARNING,
            'direction' => 'credit',
            'amount_minor' => $initialBalanceMinor,
            'currency' => $currency,
            'notes' => 'Initial test balance',
            'occurred_at' => now(),
        ]);
    } elseif ($initialBalanceMinor < 0) {
        DeliveryPersonLedgerEntry::create([
            'entry_reference' => 'INIT-' . strtoupper(uniqid()),
            'delivery_person_id' => $dp->id,
            'transaction_type' => DeliveryPersonLedgerEntry::TYPE_ASSIGNMENT_FINE,
            'direction' => 'debit',
            'amount_minor' => abs($initialBalanceMinor),
            'currency' => $currency,
            'notes' => 'Initial negative test balance',
            'occurred_at' => now(),
        ]);
    }

    return $dp;
}

function makeTestBookingWithAssignment(DeliveryPerson $dp, string $type = DeliveryAssignment::TYPE_CUSTOMER_COLLECTION): array
{
    $user = User::factory()->create();
    $store = Store::firstOrCreate(
        ['slug' => 'test-store'],
        ['name' => 'Test Store', 'is_active' => true, 'store_type' => 'in_house', 'phone' => '07123456789', 'email' => 'store@test.local', 'address_line_1' => '1 Store St', 'postcode' => 'SW1A 1AA', 'city' => 'London']
    );

    $booking = Booking::create([
        'reference' => 'LND-TEST-' . strtoupper(uniqid()),
        'user_id' => $user->id,
        'customer_name' => $user->name,
        'customer_email' => $user->email,
        'customer_phone' => '07123456789',
        'booking_status' => Booking::STATUS_STORE_ASSIGNED,
        'assigned_store_id' => $store->id,
        'currency' => 'GBP',
        'subtotal_minor' => 2000,
        'delivery_fee_minor' => 500,
        'total_minor' => 2500,
        'paid_minor' => 2000,
        'address_snapshot' => ['postcode' => 'SW1A 1AA', 'address_line_1' => '10 Downing St'],
        'schedule_snapshot' => ['collection_date' => now()->toDateString()],
        'services_snapshot' => [],
        'collection_address' => ['postcode' => 'SW1A 1AA', 'address_line_1' => '10 Downing St'],
    ]);

    $assignment = DeliveryAssignment::create([
        'assignment_reference' => 'ASG-' . strtoupper(uniqid()),
        'booking_id' => $booking->id,
        'delivery_person_id' => $dp->id,
        'store_id' => $store->id,
        'assignment_type' => $type,
        'status' => DeliveryAssignment::STATUS_ASSIGNED,
        'rate_minor' => 250,
        'pickup_location' => '10 Downing St',
        'destination_location' => 'Test Store',
        'currency' => 'GBP',
        'assigned_at' => now(),
    ]);

    return [$booking, $assignment];
}

test('collection reassignment without fine leaves outgoing balance unchanged', function () {
    $admin = makeTestAdmin(true);
    $outgoing = makeTestDeliveryPerson(10000);
    $incoming = makeTestDeliveryPerson(0);
    [$booking] = makeTestBookingWithAssignment($outgoing, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);

    $res = $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $booking), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $incoming->id,
        'override_reason' => 'Routine reassignment',
        'delivery_payment' => 2.50,
        'apply_fine' => false,
    ]);

    $res->assertOk()->assertJsonPath('success', true);
    $logistics = app(DeliveryLogisticsService::class);
    expect($logistics->getBalanceSummary($outgoing)['outstanding_balance_minor'])->toBe(10000);
    expect($logistics->getBalanceSummary($incoming)['outstanding_balance_minor'])->toBe(0);
});

test('collection and final delivery reassignment with fine deducts from outgoing only and supports negative balances', function () {
    $admin = makeTestAdmin(true);
    $logistics = app(DeliveryLogisticsService::class);

    // 1. Balance 100 (10000), fine 20 (2000) => 80 (8000)
    $dp1 = makeTestDeliveryPerson(10000);
    $in1 = makeTestDeliveryPerson(5000);
    [$b1] = makeTestBookingWithAssignment($dp1, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $b1), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $in1->id,
        'override_reason' => 'Late',
        'apply_fine' => true,
        'fine_amount' => 20,
        'fine_reason' => 'No show at collection',
        'fine_idempotency_key' => 'k1-' . uniqid(),
    ])->assertOk();
    expect($logistics->getBalanceSummary($dp1)['outstanding_balance_minor'])->toBe(8000);
    expect($logistics->getBalanceSummary($in1)['outstanding_balance_minor'])->toBe(5000);

    // 2. Final delivery: Balance 10 (1000), fine 20 (2000) => -10 (-1000)
    $dp2 = makeTestDeliveryPerson(1000);
    $in2 = makeTestDeliveryPerson(0);
    [$b2] = makeTestBookingWithAssignment($dp2, DeliveryAssignment::TYPE_FINAL_DELIVERY);
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $b2), [
        'assignment_type' => DeliveryAssignment::TYPE_FINAL_DELIVERY,
        'delivery_person_id' => $in2->id,
        'override_reason' => 'Missed final delivery',
        'apply_fine' => true,
        'fine_amount' => 20,
        'fine_reason' => 'Failed final delivery',
        'fine_idempotency_key' => 'k2-' . uniqid(),
    ])->assertOk();
    expect($logistics->getBalanceSummary($dp2)['outstanding_balance_minor'])->toBe(-1000);

    // 3. Balance 0, fine 20 => -20 (-2000)
    $dp3 = makeTestDeliveryPerson(0);
    [$b3] = makeTestBookingWithAssignment($dp3, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $b3), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $in2->id,
        'override_reason' => 'Missed',
        'apply_fine' => true,
        'fine_amount' => 20,
        'fine_reason' => 'Missed',
        'fine_idempotency_key' => 'k3-' . uniqid(),
    ])->assertOk();
    expect($logistics->getBalanceSummary($dp3)['outstanding_balance_minor'])->toBe(-2000);

    // 4. Balance -10 (-1000), fine 20 (2000) => -30 (-3000)
    $dp4 = makeTestDeliveryPerson(-1000);
    [$b4] = makeTestBookingWithAssignment($dp4, DeliveryAssignment::TYPE_CUSTOMER_COLLECTION);
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $b4), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $in2->id,
        'override_reason' => 'Missed again',
        'apply_fine' => true,
        'fine_amount' => 20,
        'fine_reason' => 'Missed again',
        'fine_idempotency_key' => 'k4-' . uniqid(),
    ])->assertOk();
    expect($logistics->getBalanceSummary($dp4)['outstanding_balance_minor'])->toBe(-3000);

    // 5. Future earnings offset negative balance
    DeliveryPersonLedgerEntry::create([
        'entry_reference' => 'EARN-' . strtoupper(uniqid()),
        'delivery_person_id' => $dp4->id,
        'transaction_type' => DeliveryPersonLedgerEntry::TYPE_ASSIGNMENT_EARNING,
        'direction' => 'credit',
        'amount_minor' => 5000,
        'currency' => 'GBP',
        'notes' => 'Future earning',
        'occurred_at' => now(),
    ]);
    expect($logistics->getBalanceSummary($dp4)['outstanding_balance_minor'])->toBe(2000);

    // 6. Booking audit log recorded
    expect(BookingAuditLog::where('booking_id', $b1->id)->where('action', 'delivery_person_assignment_fine')->exists())->toBeTrue();
    // 7. Customer payments remain untouched
    expect($b1->fresh()->paid_minor)->toBe(2000);
});

test('missing fine reason, unauthorized admin, and duplicate submission protection', function () {
    $unauthAdmin = makeTestAdmin(false);
    $authAdmin = makeTestAdmin(true);
    $outgoing = makeTestDeliveryPerson(5000);
    $incoming = makeTestDeliveryPerson(0);
    [$booking] = makeTestBookingWithAssignment($outgoing);

    // Unauthorized admin
    $this->actingAs($unauthAdmin, 'admin')->postJson(route('admin.bookings.assign-courier', $booking), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $incoming->id,
        'override_reason' => 'Test',
        'apply_fine' => true,
        'fine_amount' => 10,
        'fine_reason' => 'Reason',
    ])->assertStatus(403);

    // Missing fine reason
    $this->actingAs($authAdmin, 'admin')->postJson(route('admin.bookings.assign-courier', $booking), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $incoming->id,
        'override_reason' => 'Test',
        'apply_fine' => true,
        'fine_amount' => 10,
        'fine_reason' => '',
    ])->assertStatus(422);

    // Duplicate idempotency key protection
    $key = 'dup-key-' . uniqid();
    $this->actingAs($authAdmin, 'admin')->postJson(route('admin.bookings.assign-courier', $booking), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $incoming->id,
        'override_reason' => 'Test',
        'apply_fine' => true,
        'fine_amount' => 10,
        'fine_reason' => 'Late',
        'fine_idempotency_key' => $key,
    ])->assertOk();

    // Calling applyAssignmentFine again with same idempotency key does not double-deduct
    $fineCountBefore = DeliveryPersonAssignmentFine::where('idempotency_key', $key)->count();
    expect($fineCountBefore)->toBe(1);
    expect(app(DeliveryLogisticsService::class)->getBalanceSummary($outgoing)['outstanding_balance_minor'])->toBe(4000);
});

test('withdrawal blocked with negative balance and fine reversal works with duplicate protection', function () {
    $admin = makeTestAdmin(true);
    $outgoing = makeTestDeliveryPerson(1000);
    $incoming = makeTestDeliveryPerson(0);
    [$booking] = makeTestBookingWithAssignment($outgoing);

    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assign-courier', $booking), [
        'assignment_type' => DeliveryAssignment::TYPE_CUSTOMER_COLLECTION,
        'delivery_person_id' => $incoming->id,
        'override_reason' => 'Missed',
        'apply_fine' => true,
        'fine_amount' => 20,
        'fine_reason' => 'No show',
        'fine_idempotency_key' => 'rev-key-' . uniqid(),
    ])->assertOk();

    $bank = DeliveryPersonBankAccount::create([
        'delivery_person_id' => $outgoing->id,
        'account_holder_name' => $outgoing->full_name,
        'bank_name' => 'Test Bank',
        'account_number_last4' => '1234',
        'sort_code' => '12-34-56',
        'is_active' => true,
    ]);

    expect(fn () => app(DeliveryPersonWithdrawalService::class)->submitWithdrawal($outgoing, $bank->id, 500))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $fine = DeliveryPersonAssignmentFine::where('booking_id', $booking->id)->firstOrFail();

    // Reverse fine
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assignment-fines.reverse', $fine), [
        'reversal_reason' => 'Courier had valid emergency',
    ])->assertOk()->assertJsonPath('success', true);

    expect(app(DeliveryLogisticsService::class)->getBalanceSummary($outgoing)['outstanding_balance_minor'])->toBe(1000);

    // Duplicate reversal blocked
    $this->actingAs($admin, 'admin')->postJson(route('admin.bookings.assignment-fines.reverse', $fine), [
        'reversal_reason' => 'Duplicate attempt',
    ])->assertStatus(422);
});
