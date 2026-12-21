# FRESH GO LAUNDRY & DRY CLEANING MANAGEMENT SYSTEM — COMPLETE SYSTEM PROCESS & ARCHITECTURE DOCUMENTATION

> **Document Purpose:** Comprehensive, code-verified technical and business-process reference for the Fresh Go Laravel application (`e:\xampp\htdocs\laundry-app`). Designed so any engineer or AI assistant can understand the end-to-end architecture, operational workflows, financial ledgers, database relationships, security boundaries, and known implementation gaps without access to prior conversations.
>
> **Verification Basis:** Static inspection of `composer.json`, `modules_statuses.json`, `bootstrap/app.php`, `config/auth.php`, `config/permission.php`, `config/visible_admin.json`, `routes/*.php`, `Modules/Admin/routes/web.php`, `app/Models/*`, `app/Services/*`, `app/Http/Controllers/*`, `Modules/Admin/App/*`, `database/migrations/*`, and `resources/views/*`.

---

## Table of Contents

- [1. AI Quick Context](#1-ai-quick-context)
- [2. System Overview](#2-system-overview)
- [3. Technology & Architecture](#3-technology--architecture)
- [4. User Roles, Guards & Permissions](#4-user-roles-guards--permissions)
- [5. Customer Journey (Registration to Completion)](#5-customer-journey-registration-to-completion)
- [6. Complete Booking Lifecycle](#6-complete-booking-lifecycle)
- [7. Booking Cancellation Rules](#7-booking-cancellation-rules)
- [8. Booking Stage Clear (Admin Workflow Recovery)](#8-booking-stage-clear-admin-workflow-recovery)
- [9. Delivery Person Collection Process](#9-delivery-person-collection-process)
- [10. Delivery Person Pickup Photos](#10-delivery-person-pickup-photos)
- [11. Delivery Person Navigation](#11-delivery-person-navigation)
- [12. Store Operations & Portal](#12-store-operations--portal)
- [13. QR Tag Management](#13-qr-tag-management)
- [14. OTP Verification System](#14-otp-verification-system)
- [15. Final Delivery Process](#15-final-delivery-process)
- [16. Discounts & Promotions](#16-discounts--promotions)
- [17. Customer Wallet System](#17-customer-wallet-system)
- [18. Mandatory Initial Payment](#18-mandatory-initial-payment)
- [19. Wallet Cancellation & Reservation Release](#19-wallet-cancellation--reservation-release)
- [20. Payment System (Stripe, PayPal & COD)](#20-payment-system-stripe-paypal--cod)
- [21. Store Commission Calculations](#21-store-commission-calculations)
- [22. Delivery Person Earnings & Withdrawals](#22-delivery-person-earnings--withdrawals)
- [23. Admin Current Account (`/admin/current-account`)](#23-admin-current-account-admincurrent-account)
- [24. Admin My Income Report (`/admin/reports/my-income`)](#24-admin-my-income-report-adminreportsmy-income)
- [25. Admin Settings Modules](#25-admin-settings-modules)
- [26. Website Manager](#26-website-manager)
- [27. Admin Sidebar & Visibility Configuration](#27-admin-sidebar--visibility-configuration)
- [28. Database Architecture](#28-database-architecture)
- [29. API & AJAX Endpoint Reference](#29-api--ajax-endpoint-reference)
- [30. Notifications & Background Operations](#30-notifications--background-operations)
- [31. Security & File Access](#31-security--file-access)
- [32. Critical Business Rules & Invariants](#32-critical-business-rules--invariants)
- [33. Mermaid Workflow Diagrams](#33-mermaid-workflow-diagrams)
- [34. Financial Calculation Examples (Illustrative)](#34-financial-calculation-examples-illustrative)
- [35. Known Issues, Risks & Implementation Gaps](#35-known-issues-risks--implementation-gaps)
- [36. Implementation Status Matrix](#36-implementation-status-matrix)
- [37. Source File Reference Index](#37-source-file-reference-index)
- [38. Open Questions & Unverified Behavior](#38-open-questions--unverified-behavior)
- [39. Documentation Revision Information](#39-documentation-revision-information)

---

## 1. AI Quick Context

**Fresh Go** is a multi-portal Laravel 13 (`^13.17`) laundry and dry-cleaning management platform running on PHP `^8.3` with `nwidart/laravel-modules` (`Modules/Admin`) and `spatie/laravel-permission` (`^8.3`).

### Core Portals & Authentication Guards
The application operates **four isolated session guards** (`config/auth.php`):
1. **Customer (`web` guard -> `App\Models\User`)**: Public storefront, multi-step booking checkout, passwordless email OTP login, `My Orders`, `My Wallet`, and claims/refunds.
2. **Admin (`admin` guard -> `Modules\Admin\Models\Admin`)**: Full operational control, booking assignments, Stage Clear, cancellations, QR tag inventory, financial ledgers (`/admin/current-account`, `/admin/reports/my-income`), payouts/withdrawals, Website Manager, and system settings.
3. **Store (`store` guard -> `App\Models\StoreUser`)**: In-house (`my_store`) and vendor (`vendor_store`) store portals for handover acceptance, QR bag verification, processing, Store Complete, pickup requests, and store withdrawals.
4. **Delivery Person (`delivery_person` guard -> `Modules\Admin\Models\DeliveryPerson`)**: Independent **Collection** (`customer_collection`, `COL-{id}`) and **Final Delivery** (`final_delivery`, `DEL-{id}`) job portals, item review/edits, OTP verification, cash/transfer collection, pickup photos, QR tag assignment, store navigation, earnings, cash-in-hand custody, and withdrawals.

*(Terminology note: Always use **Delivery Person** in UI and documentation, never "Courier", even though legacy code symbols such as `assignCourier` or `delivery_man_assigned` exist internally.)*

### 11-Stage Operational Booking Lifecycle (`App\Models\Booking::OPERATIONAL_STATUSES`)
1. `processing` → 2. `store_assigned` → 3. `delivery_man_assigned` → 4. `finalized` → 5. `delivery_man_picked_up` → 6. `store_received` → 7. `store_processing` → 8. `store_complete` → 9. `delivery_man_assigned_for_store_pickup` → 10. `on_delivery` → 11. `completed` (plus terminal `cancelled`, and pre-confirmation `pending_initial_payment`).

### Key Financial & Operational Rules
- **Mandatory Initial Payment & Customer Wallet:** When enabled, `Required Initial Payment = min(configured_amount, final_payable)`. Checkout consumes `customer_wallets.available_minor` first (`wallet_used = min(available, required)`), and only `max(0, required - wallet_used)` is charged online via Stripe. Funds move into `reserved_minor` (`total_minor = available_minor + reserved_minor`).
- **Discounts:** Managed in `discounts` / `discount_targets` (service, category, item; percentage or fixed; no stacking—highest monetary savings wins, tie-break `priority ASC, id ASC`). All discounts are hardcoded `funding_type = 'fresh_go'`; **Store contractual earnings are calculated on the pre-discount `items_subtotal_minor`** (`StoreEarningsService`).
- **Two Independent Delivery Person Legs:** Collection (`customer_collection`) is credited to `delivery_person_ledger_entries` at **Store Handover Acceptance**; Final Delivery (`final_delivery`) is credited at **Booking Completion**. Tips (`bookings.tip_amount_minor`) are split 50/50 (`intdiv(total, 2)` to collection, remainder to final delivery).
- **Cash Custody vs Earnings:** Cash collected by a Delivery Person (`cash_in_hand`) is tracked in `delivery_person_cash_transactions` as custodial liability owed to Admin (`delivery_person_settlements`), completely separate from `delivery_person_ledger_entries` (earned wages).
- **Strict Guards:**
  - Customer cancellation is permanently blocked once any `customer_collection` `DeliveryAssignment` has **ever** been created (`BookingCancellationService::canCustomerCancel`).
  - Admin backward **Stage Clear** is permanently blocked if any verified `stripe` or `paypal` payment exists in `booking_customer_payments` (`BookingStageResetService::hasVerifiedOnlinePayment`), even if later refunded.
  - `Store Complete` requires all active `laundry_tag_booking_assignments` (`active_lock = 1`) to have `store_processing_completed_at !== null`.

---

## 2. System Overview

Fresh Go connects Customers, In-House/Vendor Laundry Stores, Delivery Persons, and Platform Admins:
- **Public Website (`routes/web.php`):** CMS-driven Homepage (`/`), Services catalog (`/services`), About, Contact, and Delivery Person Join application.
- **Customer Panel (`routes/web.php`):** Multi-step booking flow, My Orders (`/my-orders`), My Wallet (`/my-wallet`), online payments (Stripe/PayPal), and cancellation.
- **Store Panel (`routes/store.php`):** Dashboard, Bookings, Handovers, QR Tag Verification, Account, Earnings, Reports & Analytics, Profile.
- **Delivery Person Panel (`routes/delivery_person.php`):** Dashboard, All Bookings, Collections, Final Deliveries, Earnings, Cash Account, Settlements, Reports & Analytics, Profile.
- **Admin Panel (`Modules/Admin/routes/web.php`):** Full back-office management, financial accounting, settings, and CMS.

Modules communicate through shared Eloquent models in `App\Models\*` and `Modules\Admin\Models\*`, centralized domain services in `App\Services\*`, and immutable ledger tables (`booking_audit_logs`, `store_transactions`, `delivery_person_ledger_entries`, `customer_wallet_transactions`, `admin_account_transactions`).

---

## 3. Technology & Architecture

| Component | Details | Source |
| :--- | :--- | :--- |
| **PHP / Framework** | PHP `^8.3`, Laravel `^13.17` | `composer.json` |
| **Modularization** | `nwidart/laravel-modules` `^13.3` (`Admin: true`) | `composer.json`, `modules_statuses.json` |
| **Authorization** | `spatie/laravel-permission` `^8.3` | `composer.json`, `config/permission.php` |
| **Payments** | `stripe/stripe-php` `^23.1`, PayPal REST v2 (HTTP) | `composer.json`, `app/Services/*` |
| **PDF & QR** | `barryvdh/laravel-dompdf`, `chillerlan/php-qrcode` | `composer.json` |
| **Testing** | `pestphp/pest` `^4.7`, `pestphp/pest-plugin-laravel` `^4.1` | `composer.json` |
| **Frontend** | Laravel Blade, Bootstrap 5, Select2, Chart.js, Leaflet 1.9.4 + OSM/OSRM | `resources/views/*` |

---

## 4. User Roles, Guards & Permissions

### Authentication Guards (`config/auth.php`)
| Guard | Driver | Provider | Model | Middleware |
| :--- | :--- | :--- | :--- | :--- |
| `web` (default) | `session` | `users` | `App\Models\User` | `auth` |
| `admin` | `session` | `admins` | `Modules\Admin\Models\Admin` | `auth:admin`, `not_blocked:admin` |
| `store` | `session` | `store_users` | `App\Models\StoreUser` | `auth:store`, `store.active` |
| `delivery_person` | `session` | `delivery_persons` | `Modules\Admin\Models\DeliveryPerson` | `auth:delivery_person`, `delivery_person.active` |

- **Super Admin Bypass:** `app/Providers/AppServiceProvider.php:34-36` defines `Gate::before` granting all abilities when `$user->hasRole('super-admin', 'admin')`.
- **Middleware Aliases (`bootstrap/app.php:68-75`):** `not_blocked` (`EnsureAccountNotBlocked`), `store.active` (`EnsureStoreUserActive`), `delivery_person.active` (`EnsureDeliveryPersonActive`), plus Spatie `role`, `permission`, `role_or_permission`.

---

## 5. Customer Journey (Registration to Completion)

1. **Login & Registration (`CustomerAuthController`, `routes/web.php`):**
   - Passwordless email OTP via `GET /login`, `POST /login/otp`, `GET /login/verify`, `POST /login/verify`.
   - New or incomplete customers are redirected to `GET /register/complete` (`customer.register.show`) -> `POST /register/complete`.
   - Guest bookings matching the verified email are linked via `Booking::associateVerifiedUserBookings($user)`.
2. **Browsing & Service Selection:**
   - Homepage (`/`) and Services (`/services`) render CMS payloads from `homepage_contents` (`HomepageContentService`, `ServicesPageContentService`) with active `Discount` badges.
3. **Booking Creation & Checkout (`BookingAddressController`, `BookingPricingService`):**
   - `GET /booking/confirm` (`booking.confirm`) & `POST /booking/confirm` (`booking.confirm.store`).
   - Pricing: `estimated_total_minor = max(min_order_minor, estimated_services_minor) + service_fee_minor + collection_delivery_fee_minor + tip_minor - discount_minor`.
   - Idempotency key: `sha1(fingerprint . '|' . methodKey . '|' . sessionId)`.
   - If `additional_payment_minor > 0` (initial payment not fully covered by wallet), booking is created as `booking_status = 'pending_initial_payment'`, `is_locked = false`. Once Stripe initial payment succeeds, `booking_status` becomes `confirmed`, `is_locked = true`.
4. **My Orders & Tracking (`CustomerBookingController`):**
   - `GET /my-orders` (`orders.index`), `GET /my-orders/{reference}` (`orders.show`), `GET /my-orders/{reference}/payment-status` (`orders.payment-status`).
5. **Post-Weighing Payment, Cancellation & Completion:**
   - Customer can pay outstanding balance via Stripe (`orders.pay.stripe`, `orders.stripe.payment-intent`) or PayPal (`orders.pay.paypal`), or cancel pre-assignment (`orders.cancel`).

---

## 6. Complete Booking Lifecycle

### Status Constants (`App\Models\Booking`)
- **Pre-confirmation:** `'pending_initial_payment'` (set during checkout if online initial payment is pending).
- **11-Stage Operational Workflow (`Booking::OPERATIONAL_STATUSES`):**
  1. `processing` (`STATUS_PROCESSING`)
  2. `store_assigned` (`STATUS_STORE_ASSIGNED`)
  3. `delivery_man_assigned` (`STATUS_DELIVERY_MAN_ASSIGNED`)
  4. `finalized` (`STATUS_FINALIZED`)
  5. `delivery_man_picked_up` (`STATUS_DELIVERY_MAN_PICKED_UP`)
  6. `store_received` (`STATUS_STORE_RECEIVED`)
  7. `store_processing` (`STATUS_STORE_PROCESSING`)
  8. `store_complete` (`STATUS_STORE_COMPLETE`)
  9. `delivery_man_assigned_for_store_pickup` (`STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP`)
  10. `on_delivery` (`STATUS_ON_DELIVERY`)
  11. `completed` (`STATUS_COMPLETED`)
- **Terminal Cancellation:** `cancelled` (`STATUS_CANCELLED`).
- **Legacy Statuses:** `confirmed`, `awaiting_collection`, `collected`, `weighed`, `in_progress`, `ready_for_delivery`, `out_for_delivery`, `delivered`.

```mermaid
stateDiagram-v2
    [*] --> pending_initial_payment: Online initial payment due
    pending_initial_payment --> processing: Initial payment verified
    [*] --> processing: Confirmed (no online initial due)
    processing --> store_assigned: Admin assigns Store
    store_assigned --> delivery_man_assigned: Admin assigns Collection DP
    delivery_man_assigned --> finalized: DP finalizes items & payment (+OTP if enabled)
    finalized --> delivery_man_picked_up: DP marks Picked Up
    delivery_man_picked_up --> store_received: DP requests Store Handover
    store_received --> store_processing: Store accepts Handover
    store_processing --> store_complete: All active QR tags completed
    store_complete --> delivery_man_assigned_for_store_pickup: Admin assigns Final DP & Store sends Pickup Request
    delivery_man_assigned_for_store_pickup --> on_delivery: Final DP confirms Store Pickup
    on_delivery --> completed: Final DP confirms Delivered to Customer
    processing --> cancelled
    store_assigned --> cancelled
    delivery_man_assigned --> cancelled
    finalized --> cancelled
    delivery_man_picked_up --> cancelled
    store_received --> cancelled
    store_processing --> cancelled
    store_complete --> cancelled
    delivery_man_assigned_for_store_pickup --> cancelled
    on_delivery --> cancelled
```

---

## 7. Booking Cancellation Rules

Implemented centrally in `App\Services\BookingCancellationService`:

| Actor | Route & Permission | Eligibility Rules | Financial & Custody Effects |
| :--- | :--- | :--- | :--- |
| **Customer** | `POST /my-orders/{reference}/cancel` (`orders.cancel`, ownership check) | Blocked if `completed` or `cancelled`; blocked if **any** `customer_collection` `DeliveryAssignment` has **ever** existed (`deliveryAssignments()->where('assignment_type', 'customer_collection')->exists()`); blocked if `booking_status` is `delivery_man_assigned` or later. | Sets `booking_status = 'cancelled'`, `cancelled_at`, `cancellation_reason`. Calls `CustomerWalletService::releaseBookingReservation()` if `wallet_allocated_minor > 0 && empty($locked->store_id)` *(see Gap #1)*. |
| **Admin** | `POST /admin/bookings/{booking}/cancel` (`admin.bookings.cancel`, `permission:cancel-bookings,admin`) | Allowed at any stage **except** `completed` or `cancelled`. | Sets `cancelled_by_admin_id`. Records optional manual charge (`manual_charge_minor`, `manual_charge_status = 'recorded_outstanding'`) and `physical_custody_follow_up_required` flag in `booking_audit_logs`. Does **not** auto-release wallet reservation. |

---

## 8. Booking Stage Clear (Admin Workflow Recovery)

- **Service & Controller:** `App\Services\BookingStageResetService`, `Modules\Admin\App\Http\Controllers\BookingManagementController` (`stageResetOptions`, `stageResetPreview`, `stageReset`).
- **Routes (`permission:manage-bookings,admin`):** `GET /admin/bookings/{booking}/stage-reset/options`, `POST .../preview`, `POST /admin/bookings/{booking}/stage-reset`.
- **Online Payment Lock (`hasVerifiedOnlinePayment`):** Permanently blocks backward stage resets (`code = 'ONLINE_PAYMENT_STAGE_RESET_LOCKED'`) if `booking_customer_payments` has any `stripe` or `paypal` record with `status IN ('paid','succeeded','captured','completed','refunded','partially_refunded')` or `verified_at IS NOT NULL`.
- **Custody & Dependent Reconciliation:**
  - Blocks if `booking_store_handovers` has `status = 'accepted'` and target is earlier than `store_received`.
  - Blocks if `customer_collection` assignment has `picked_up_at !== null` and target is `processing`.
  - On `execute()`: unsets stages after target in `completed_operational_stages`; if resetting before `store_assigned`, clears `assigned_store_id` and sets `booking_store_assignments.is_current = false`; if before `delivery_man_assigned` or `delivery_man_assigned_for_store_pickup`, marks active assignments `cancelled`; logs `stage_reset_by_admin` in `booking_audit_logs`.

---

## 9. Delivery Person Collection Process

- **Guard & Eligibility:** `delivery_person` guard (`EnsureDeliveryPersonActive` requires `portal_access_enabled`, `work_status === 'active'`, not trashed, password set).
- **Routes (`routes/delivery_person.php`):** `DeliveryPersonBookingController`:
  1. **Item Review & Edit:** `edit`, `update`, `addCategory`, `removeCategory` (`403` if tampering with `assigned_store_id`, fees, tips, discounts, or `actual_unit_price`).
  2. **OTP Verification:** `bookings.otp.send`, `bookings.otp.verify`, or `bookings.verify-without-otp` (only when `BookingOtpSettingController::isOtpRequired()` is false).
  3. **Payment Collection:** `bookings.payments.cash` (`CollectionPaymentService::recordCashInHand`) or `bookings.payments.transfer` (`recordOnlineTransferClaim`). Online Stripe/PayPal endpoints return `403` for DP.
  4. **Finalize:** `bookings.finalize` -> marks `STATUS_FINALIZED`, sets `final_amount_minor`, advances `booking_status` to `delivery_man_picked_up`, creates `BookingStoreEarning` snapshot.
  5. **Mark Picked Up:** `bookings.mark-picked-up` -> marks `STATUS_DELIVERY_MAN_PICKED_UP`, advances `booking_status` to `store_received`, sets `DeliveryAssignment` to `picked_up`.
  6. **Pickup Photos & QR Tags:** Upload photos (`bookings.pickup-photos.store`) and assign QR tags (`bookings.tags.assign`).
  7. **Store Handover:** `bookings.store-handover` (`StoreHandoverService::requestHandover`) creates `booking_store_handovers` (`status = 'pending'`).

---

## 10. Delivery Person Pickup Photos

- **Table & Model:** `booking_pickup_photos` (`App\Models\BookingPickupPhoto`), stored on private `local` disk (`pickup-photos/{booking_id}/{uuid}.{ext}`).
- **Availability:** Shown once `$hasPickedUp` is true and booking is not cancelled.
- **Validation:** Max **10** photos per booking; `jpeg,jpg,png,webp`, max `5120` KB (5 MB) each; optional `notes[]` (`max:300`).
- **Permissions:**
  - **Upload:** Active `customer_collection` assignee only (`403` otherwise).
  - **View:** Streamed via `response()->file()` with `Cache-Control: private, max-age=3600` for authorized DP (`delivery-person.bookings.pickup-photos.view`), Customer (`orders.pickup-photos.view`), and Admin (`admin.bookings.pickup-photos.view`).
  - **Delete:** Uploading DP only, and only before store handover request/receipt (`422` after handover request or `store_received_at !== null`).

---

## 11. Delivery Person Navigation

- **Admin Setting:** `DeliveryPersonNavigationSettingController` (`/admin/settings/delivery-person-navigation`), stored in `settings` (`key = 'delivery_person_navigation_mode'`, default `'external'`).
- **Four Implemented Modes:**
  1. `disabled` (**Navigation Disabled**): Omits `store-navigation.blade.php` completely (no HTML, Leaflet, or geolocation JS); `POST /delivery-person/bookings/{booking}/navigation/route` returns `403`.
  2. `external` (**Google Maps Only**): Google Maps directions link + embedded `<iframe>`.
  3. `internal` (**Fresh Go Navigation Only**): Leaflet 1.9.4 + OSM tiles + `navigator.geolocation` + OSRM (`config('services.osrm.url', 'https://router.project-osrm.org')`) via `delivery-person.bookings.navigation.route` (throttled `120,1`).
  4. `both` (**Comparison Mode**): Bootstrap pill tabs switching between Fresh Go Navigation and Google Maps.
- **Eligibility:** Rendered in `resources/views/delivery-person-portal/bookings/show.blade.php` only when `$ctx['is_collection_assignee'] && $isPickedUpDone`.

---

## 12. Store Operations & Portal

- **Guard & Eligibility:** `store` guard (`EnsureStoreUserActive` requires `is_active`, active non-trashed `Store`).
- **In-House (`my_store`) vs Vendor (`vendor_store`):** Both use the same Store Portal workflow. `StoreEarningsService` creates `BookingStoreEarning` snapshots whenever `stores.commission_rate !== null`. `MyIncomeReportService` only deducts `net_store_earnings_minor` as a cost for `vendor` stores.
- **Workflow (`StoreDashboardController`, `StoreHandoverService`, `StorePickupDeliveryService`):**
  1. **Assignment:** Admin assigns store (`admin.bookings.assign-store`) -> `booking_store_assignments` (`is_current = true`).
  2. **Handover Acceptance:** `store.handovers.accept` marks `booking_store_handovers` `accepted`, syncs QR tags to `at_store`, marks `STATUS_STORE_RECEIVED`, moves `booking_status` to `store_processing`, marks collection `DeliveryAssignment` `completed`, and credits collection DP's earnings.
  3. **Processing & Store Complete:** `store.bookings.mark-complete` requires `STATUS_FINALIZED` done, `isInvoiceEligible()`, and **all active QR tags (`active_lock = 1`)** having `store_processing_completed_at !== null`. Advances `booking_status` to `delivery_man_assigned_for_store_pickup`.
  4. **Pickup Request:** `store.bookings.pickup-request` creates `booking_store_pickup_requests` (`SPR-{year}-{id}`) for the assigned Final Delivery Person.

---

## 13. QR Tag Management

- **Tables & Models:** `laundry_tags` (`App\Models\LaundryTag`), `laundry_tag_batches`, `laundry_tag_allocations`, `laundry_tag_booking_assignments` (unique `(tag_id, active_lock)`), `laundry_tag_events`.
- **Format & Security (`LaundryTagQrService`):** Code `FG-T-000001`; HMAC-SHA256 signature (`substr(hash_hmac('sha256', $code, config('app.key')), 0, 10)`).
- **Lifecycle:**
  1. Admin generates batch (`max 500`, `LaundryTagService::generateBatch`), prints PDF, and allocates `available` tags to a DP (`allocated`).
  2. DP scans/assigns to collection booking (`BookingTagAssignmentService::verifyAndAssignToCollectionBooking`) -> requires `collection_otp_verified_at !== null` and `STATUS_DELIVERY_MAN_PICKED_UP` completed; sets tag `assigned`, `active_lock = 1`.
  3. Store scans/verifies (`StoreTagVerificationController::verify` / `complete`) -> sets `store_verified_at` and `store_processing_completed_at`. When all active tags are completed, **automatically triggers `StorePickupDeliveryService::markStoreComplete()`**.
  4. Final DP collects (`in_final_delivery`) and delivers (`retired`, `active_lock = null`, never auto-recycled).

---

## 14. OTP Verification System

1. **Collection & Finalization OTP (`CollectionOtpService`, `booking_collection_otps`):**
   - 5-minute expiry, max 5 attempts, rate-limited (`3/300s` send, `5/300s` verify).
   - Controlled by Admin setting `booking_finalization_otp_enabled` (`BookingOtpSettingController`, default `'1'`).
   - When enabled, `CollectionPaymentService` requires `bookings.collection_otp_verified_at !== null` before payment recording and finalization. `BookingTagAssignmentService` always requires `collection_otp_verified_at !== null`.
2. **Customer Login OTP (`CustomerAuthController`, `customer_email_otps`):**
   - 5-minute expiry, 60s resend cooldown, max 5 attempts.
   - Controlled by `CustomerLoginOtpSettingService` (`email` vs `testing` mode; `testing` only active if `app()->environment()` in `['local','testing']` AND `CUSTOMER_TEST_OTP_ALLOWED=true`).
3. **Final Delivery OTP:** **NOT IMPLEMENTED.** `StorePickupDeliveryService::confirmDeliveredToCustomer()` does not issue or require an OTP.

---

## 15. Final Delivery Process

- **Routes (`routes/delivery_person.php`):** `DeliveryPersonBookingController::acceptPickupRequest`, `declinePickupRequest`, `confirmStorePickup`, `confirmDelivered`.
- **Service (`App\Services\StorePickupDeliveryService`):**
  1. **Accept / Decline:** Accepting sets `BookingStorePickupRequest` `accepted` and `DeliveryAssignment` `accepted`. Declining marks pickup request `declined` and `DeliveryAssignment` `failed` (`earnings_status = 'not_payable'`).
  2. **Confirm Collected From Store:** Sets pickup request `collected`, `DeliveryAssignment` `picked_up`, `booking_status = 'on_delivery'`, tags `in_final_delivery`.
  3. **Confirm Delivered to Customer:** Requires `booking_status === 'on_delivery'` and `collected` pickup request. Sets `booking_status = 'completed'`, retires tags, and calls `BookingFinancialSettlementService::settleCompletedBooking()` (credits Final DP earnings + tip share, credits Store account, posts Admin delivery margin/shortfall).

---

## 16. Discounts & Promotions

- **Tables & Models:** `discounts` (`App\Models\Discount`), `discount_targets` (`App\Models\DiscountTarget`), `discount_audit_logs`, plus snapshot columns on `bookings` (`discount_minor`, `discount_id`, `discount_snapshot`) and `booking_operational_items`.
- **Target Types:** `service`, `category`, `item` with `selection_mode` (`single`, `multiple`, `all`). Promo codes are **NOT IMPLEMENTED** (`BookingAddressController::updateConfirmOptions` returns `422`).
- **Conflict Rule (`DiscountPricingService::evaluateLine`):** **No stacking.** At most 1 discount applies per line—the one yielding the **highest actual monetary savings**, breaking ties by `priority ASC, id ASC`.
- **Fresh Go Funding Policy:** `DiscountController::store` and `update` hardcode `funding_type = 'fresh_go'`. `StoreEarningsService` computes store share on **pre-discount** `items_subtotal_minor`, so Vendor Stores bear **0%** of discount costs; `BookingProfitService` deducts `discount_minor` 100% from Fresh Go's platform contribution.

---

## 17. Customer Wallet System

- **Tables & Models:** `customer_wallets` (`App\Models\CustomerWallet`: `available_minor`, `reserved_minor`, `total_minor`) and `customer_wallet_transactions` (`App\Models\CustomerWalletTransaction`).
- **Invariant (`CustomerWalletService`):** Every mutation runs inside `DB::transaction` with `lockForUpdate()`, maintaining `total_minor = available_minor + reserved_minor`.
- **Ledger Types:** `initial_payment_credit`, `booking_reservation`, `reservation_release`, `admin_adjustment` (plus defined constants `booking_allocation`, `refund_credit`, `wallet_debit` not currently emitted by `CustomerWalletService`).
- **Outstanding Balance Integration (`CollectionPaymentService::getPaymentState`):**
  - `walletOnlyMinor = max(0, wallet_allocated_minor - initialConfirmedOnlineMinor)`
  - `outstandingMinor = max(0, totalMinor - totalConfirmedMinor - walletOnlyMinor)`

---

## 18. Mandatory Initial Payment

- **Admin Settings (`CustomerWalletController`):** `settings` keys `initial_payment_enabled` (default `'0'`), `initial_payment_amount_minor` (default `0`).
- **Checkout Formulas (`CustomerWalletService::calculateCheckoutBreakdown`):**
  - `required_minor = min(configured_amount_minor, finalPayableMinor)` (when enabled and `> 0`)
  - `wallet_used_minor = min(available_minor, required_minor)`
  - `additional_payment_minor = max(0, required_minor - wallet_used_minor)`
- **Enforcement:** COD is blocked (`422`) when `additional_payment_minor > 0`. Stripe initial checkout (`booking.stripe.initial-checkout` / `initial-intent` / `initial-confirm`) uses idempotency keys and calls `creditAndReserveForBooking()` to credit `available_minor` and immediately reserve `min(available_minor, required_minor)` into `reserved_minor`.
- **Known Gap:** `BookingAddressController::storeConfirmStep:2677` redirects PayPal initial payments to `route('booking.paypal.create', ...)`, which is **not defined** in `routes/web.php` (see Gap #2).

---

## 19. Wallet Cancellation & Reservation Release

- **Customer Cancellation (`BookingCancellationService::cancelByCustomer`):** Automatically calls `CustomerWalletService::releaseBookingReservation()` if `wallet_allocated_minor > 0 && empty($locked->store_id)` *(Note: `bookings` table uses `assigned_store_id`, not `store_id`—see Gap #1)*.
- **Admin Cancellation (`cancelByAdmin`):** Does **not** auto-release; Admin must review and release manually via `GET /admin/customer-wallets/bookings/{booking}/release-preview` and `POST /admin/customer-wallets/bookings/{booking}/release` (`admin.customer-wallets.release`).
- **Idempotency:** `releaseBookingReservation()` uses `idempotency_key = "release:{$booking->id}:{$allocated}"`, moves `min(allocated, reserved_minor)` from `reserved_minor` to `available_minor`, and sets `bookings.wallet_allocated_minor = 0`, `initial_payment_status = 'refunded'`.

---

## 20. Payment System (Stripe, PayPal & COD)

- **Gateway Config:** `payment_gateways` table (`stripe`, `paypal`, `cod`), credentials encrypted via `Crypt::encryptString()`.
- **Stripe (`StripePaymentController`, `StripePaymentService`, `StripeFeeReconciliationService`):**
  - Supports initial payment Checkout/PaymentIntent, post-weighing Checkout/PaymentIntent, off-session saved-card charges, and `POST /stripe/webhook` (CSRF-exempt, signature-verified, deduplicated via `stripe_webhook_events`).
  - `recordVerifiedGatewayPayment()` triggers `StripeFeeReconciliationService::reconcilePayment()` to record `gateway_gross_minor`, `gateway_fee_minor`, and `gateway_net_minor` on `booking_customer_payments`.
- **PayPal (`PayPalPaymentController`, `PayPalPaymentService`):**
  - Supports post-weighing Orders v2 (`orders.pay.paypal` -> `booking.paypal.capture`) and `POST /paypal/webhook` (CSRF-exempt, verified via `/v1/notifications/verify-webhook-signature`).
- **COD & Transfers (`CollectionPaymentService`):**
  - `cash_in_hand` creates confirmed `BookingCustomerPayment` + `DeliveryPersonCashTransaction` credit.
  - `online_transfer` creates `awaiting_verification` payment; Admin verifies via `admin.booking-payments.verify`.
- **Refunds:** Direct Admin Stripe refund (`admin.payments.refund`) and Claims/Policy refunds (`RefundCalculationService`, `RefundExecutionService`, `refund_transactions`).

---

## 21. Store Commission Calculations

- **Service & Model:** `App\Services\StoreEarningsService`, `booking_store_earnings` (`BookingStoreEarning`).
- **Formula:**
  - `eligible_service_amount_minor` = `items_subtotal_minor` (**pre-discount**, excludes service fee, delivery fee, and Fresh Go discounts).
  - `commission_amount_minor = (int) round(eligible_service_amount_minor * (commission_rate / 100))`
  - `net_store_earnings_minor = max(0, eligible_service_amount_minor - commission_amount_minor)`
- **Settlement Timing:** Snapshot is created at finalization, but `store_accounts.current_balance` is only credited at **Booking Completion** (`StoreAccountService::creditCompletedBooking`, idempotency key `"store-booking-earning:{$booking->id}:{$earning->id}"`).
- **Withdrawals (`StoreWithdrawalService`):** Submitting a withdrawal (`store.withdrawals.store`) immediately debits `store_accounts.current_balance` (`withdrawal_reservation`). Admin `reject` posts `withdrawal_release`; `approve` + `manually_settled` finalizes payout.

---

## 22. Delivery Person Earnings & Withdrawals

- **Rate Resolution (`DeliveryLogisticsService`):**
  - `customer_collection`: `delivery_persons.per_collection_rate_minor` if `> 0`, else 50% of `bookings.collection_delivery_fee_minor` (`intdiv(total, 2)`).
  - `final_delivery`: `delivery_persons.per_delivery_rate_minor` if `> 0`, else remaining 50% (`total - intdiv(total, 2)`).
  - Admin can override rates (`is_manual_rate_override = true`).
- **Tips:** `bookings.tip_amount_minor` is split 50/50 (`splitMinorHalf`), 100% pass-through.
- **Crediting:** Collection leg credited at **Store Handover Acceptance**; Final Delivery leg credited at **Booking Completion** (`delivery_person_ledger_entries`, `transaction_type = 'assignment_earning'`).
- **Withdrawals (`DeliveryPersonWithdrawalService`):** `POST /delivery-person/withdrawals` posts `withdrawal_reservation` debit; Admin `reject` posts `withdrawal_release`; `settle` creates `DeliveryPersonPayout` (`delivery_person_payouts`) linked to the reservation entry.

---

## 23. Admin Current Account (`/admin/current-account`)

- **Controller & Services:** `AdminAccountController`, `CurrentAccountReportService`, `AdminAccountService`.
- **Tables:** `admin_accounts`, `admin_account_transactions` (immutable), plus multi-source aggregation across `booking_customer_payments`, `delivery_person_settlements`, `store_transactions`, `store_withdrawal_requests`, `delivery_person_payouts`, `refund_transactions`, `booking_store_earnings`, and `delivery_person_ledger_entries`.
- **Metrics:** Single-currency isolated, local timezone converted to UTC. Tracks **Cash Receipts** (verified gateway receipts + DP cash remitted), **Cash Disbursements** (store payouts + DP payouts + refunds), **Net Cash Movement**, **Accrual Revenue & Payables**, and **Stripe Fee Summary**.

---

## 24. Admin My Income Report (`/admin/reports/my-income`)

- **Controller & Service:** `Modules\Admin\App\Http\Controllers\MyIncomeReportController`, `App\Services\MyIncomeReportService`.
- **Basis:** `earned` (`final_amount_minor ?? estimated_amount_minor`) vs `cash` (`booking_customer_payments.amount_minor`).
- **Contribution Formula:** `recognizedMinor - storeShareMinor (vendor only) - refundMinor - dpCostMinor - feeMinor`.
- **Critical Discrepancies Observed:** `MyIncomeReportService.php` references several non-existent columns/tables (`booking_customer_payments.stripe_fee_minor`, `delivery_assignments.earning_amount_minor`, `delivery_person_withdrawals`, `store_withdrawals`, `bookings.booking_reference`, `bookings.status`) causing `dp_cost_minor`, `gateway_fee_minor`, and settled payout summaries to return `0` (see Gap #3).

---

## 25. Admin Settings Modules

| Module | Route Name | Storage | Default |
| :--- | :--- | :--- | :--- |
| **Branding & Logo** | `admin.settings.index` | `settings` (`site_name`, `site_logo`, etc.) | — |
| **Booking Finalization OTP** | `admin.settings.booking-otp` | `settings` (`booking_finalization_otp_enabled`) | `'1'` |
| **Customer Login OTP** | `admin.website-manager.customer-login-otp.index` | `homepage_contents` (`customer_login_otp`) | `'email'` |
| **Customer Wallet & Initial Payment** | `admin.settings.customer-wallet` | `settings` (`initial_payment_enabled`, `..._amount_minor`) | `'0'` / `0` |
| **DP Navigation** | `admin.settings.dp-navigation` | `settings` (`delivery_person_navigation_mode`) | `'external'` |
| **Payment Gateways** | `admin.payment-gateways.index` | `payment_gateways` | `PaymentGatewaySeeder` |
| **Booking Fees** | `admin.booking-fees.index` | `booking_fee_settings` | — |
| **Country & Currency** | `admin.currency-settings.index` | `settings` (`default_currency`, etc.) | `'GBP'` |

---

## 26. Website Manager

- **Schema:** `homepage_contents` (`slug`, `draft_payload`, `published_payload`, `current_version_number`), `homepage_content_versions`, `homepage_media`, `contact_enquiries`.
- **Managed Pages:** Homepage (`/admin/website-manager/homepage`), Services (`/admin/website-manager/services`), About, Contact, Enquiries, Preloader, Customer Login OTP, and Delivery Person Join Page.

---

## 27. Admin Sidebar & Visibility Configuration

- **Service:** `App\Services\AdminSidebarVisibilityService` reads `config/visible_admin.json` (missing keys default to `true`).
- **Key Distinction:** `config/visible_admin.json` only hides UI links in `Modules/Admin/resources/views/shared/nav.blade.php`; actual route security is enforced by Spatie `permission:...,admin` middleware in `Modules/Admin/routes/web.php`.
- **Observed Mismatches:** `nav.blade.php` checks `view-current-account` instead of `view-admin-accounts`; several settings submenus lack `$adminMenuVisible` checks; `Hotel Management`, `Booking Schedule`, and `Booking Fee Settings` exist in `config/visible_admin.json` and routes but have no links in `nav.blade.php`.

---

## 28. Database Architecture

### Core Tables
- **Bookings & Operations:** `bookings`, `booking_audit_logs`, `booking_operational_items`, `booking_operational_categories`, `booking_store_assignments`, `booking_store_handovers`, `booking_store_pickup_requests`, `booking_collection_otps`, `booking_pickup_photos`, `booking_invoices`.
- **Delivery Persons:** `delivery_persons`, `delivery_assignments`, `delivery_person_ledger_entries`, `delivery_person_cash_transactions`, `delivery_person_settlements`, `delivery_person_withdrawal_requests`, `delivery_person_payouts`, `delivery_person_bank_accounts`.
- **Stores:** `stores`, `store_users`, `vendors`, `booking_store_earnings`, `store_accounts`, `store_transactions`, `store_withdrawal_requests`, `store_bank_accounts`.
- **Payments, Wallet & Discounts:** `booking_customer_payments`, `payment_gateways`, `stripe_webhook_events`, `refund_transactions`, `customer_wallets`, `customer_wallet_transactions`, `discounts`, `discount_targets`, `discount_audit_logs`, `admin_accounts`, `admin_account_transactions`.
- **QR Tags & CMS:** `laundry_tags`, `laundry_tag_batches`, `laundry_tag_allocations`, `laundry_tag_booking_assignments`, `laundry_tag_events`, `homepage_contents`, `homepage_content_versions`, `homepage_media`, `settings`.

---

## 29. API & AJAX Endpoint Reference

- **Customer:** `POST /my-orders/{reference}/cancel` (`orders.cancel`), `POST /my-orders/{reference}/stripe/payment-intent` (`orders.stripe.payment-intent`), `POST /my-orders/{reference}/pay/stripe` (`orders.pay.stripe`), `POST /my-orders/{reference}/pay/paypal` (`orders.pay.paypal`), `GET /my-orders/{reference}/payment-status` (`orders.payment-status`), `GET /my-wallet/data` (`customer.wallet.data`).
- **Webhooks:** `POST /stripe/webhook` (`stripe.webhook`), `POST /paypal/webhook` (`paypal.webhook`).
- **Delivery Person:** `POST /delivery-person/bookings/{booking}/otp/send` & `verify`, `POST .../payments/cash` & `transfer`, `POST .../finalize`, `POST .../mark-picked-up`, `POST .../pickup-photos`, `POST .../tags`, `POST .../store-handover`, `POST .../navigation/route`, `POST /delivery-person/withdrawals`.
- **Store:** `POST /store/handovers/{handover}/accept` & `reject`, `POST /store/tag-verification/verify` & `complete`, `POST /store/bookings/{booking}/mark-complete`, `POST /store/bookings/{booking}/pickup-request`, `POST /store/withdrawals`.
- **Admin:** `POST /admin/bookings/{booking}/assign-store`, `POST .../cancel`, `GET|POST .../stage-reset/*`, `GET /admin/current-account/transactions`, `POST /admin/settings/*`.

---

## 30. Notifications & Background Operations

- **Synchronous Mail:** `CollectionOtpMail` (collection OTP), booking notifications (`BookingManagementController::sendBookingNotification`), Final Delivery pickup request email (`StorePickupDeliveryService`).
- **Webhooks:** Asynchronous payment/refund confirmation via `POST /stripe/webhook` and `POST /paypal/webhook`.

---

## 31. Security & File Access

- **Guard Isolation:** 4 separate session guards (`web`, `admin`, `store`, `delivery_person`).
- **Private Storage:** Pickup photos stored on `local` disk (`pickup-photos/{booking_id}/...`) and streamed via authorized controller endpoints (`Cache-Control: private, max-age=3600`).
- **Credential Encryption:** Payment gateway credentials encrypted with `Crypt::encryptString()`.
- **Webhook Verification:** Stripe (`Stripe-Signature`) and PayPal (`/v1/notifications/verify-webhook-signature`) verified before processing.
- **Immutability:** `AdminAccountTransaction` and `StoreTransaction` throw `RuntimeException` on `updating` or `deleting`.

---

## 32. Critical Business Rules & Invariants

| Rule | Status | Code Reference |
| :--- | :--- | :--- |
| Customer cancellation blocked after historical Collection DP assignment | **Implemented & Enforced** | `BookingCancellationService::canCustomerCancel` |
| Backward Stage Clear blocked after verified Stripe/PayPal payment | **Implemented & Enforced** | `BookingStageResetService::hasVerifiedOnlinePayment` |
| Store Complete requires all active QR tags completed | **Implemented & Enforced** | `StorePickupDeliveryService::markStoreComplete` |
| Collection & Final Delivery earnings are distinct | **Implemented & Enforced** | `StoreHandoverService`, `BookingFinancialSettlementService` |
| Store earnings unaffected by Fresh Go-funded discounts | **Implemented & Enforced** | `StoreEarningsService::getOrCreateSnapshotForBooking` |
| Wallet invariant `total = available + reserved` | **Implemented & Enforced** | `CustomerWalletService` |
| COD custody is not Delivery Person earnings | **Implemented & Enforced** | `DeliveryPersonCashService` |
| Withdrawal approval is not bank settlement | **Implemented & Enforced** | `DeliveryWithdrawalController`, `StoreWithdrawalController` |

---

## 33. Mermaid Workflow Diagrams

```mermaid
flowchart LR
    C[Customer] -->|Booking + Initial Payment| B[Bookings]
    B -->|Assign Store| S[Store Portal]
    B -->|Assign Collection DP| DP1[Collection DP]
    DP1 -->|OTP + Payment + Photos + Tags| H[Store Handover]
    H -->|Accept| S
    S -->|QR Tag Verification| SC[Store Complete]
    SC -->|Pickup Request| DP2[Final Delivery DP]
    DP2 -->|Deliver to Customer| DONE[Completed & Settled]
```

```mermaid
flowchart TD
    A[Checkout: Required Initial Payment] --> B{Wallet Available >= Required?}
    B -->|Yes| C[Reserve from Available -> Reserved]
    B -->|No| D[Use Available + Charge Difference via Stripe]
    D --> E[Credit Wallet + Move Total to Reserved]
    C --> F[Booking Confirmed]
    E --> F
    F -->|Customer Cancels| G[Release Reserved -> Available]
    F -->|Admin Cancels| H[Manual Admin Release Review]
```

---

## 34. Financial Calculation Examples (Illustrative)

*(Note: Sample figures below are illustrative examples, not production records.)*

1. **Initial Payment + Partial Wallet:**
   - Final Payable = £40.00 (`4000`), Configured Initial Payment = £10.00 (`1000`), Wallet Available = £4.00 (`400`).
   - `Required = min(1000, 4000) = 1000` (£10.00).
   - `Wallet Used = min(400, 1000) = 400` (£4.00).
   - `New Online Payment = max(0, 1000 - 400) = 600` (£6.00).
   - Remaining Booking Payable = `4000 - 1000 = 3000` (£30.00).
2. **Fresh Go Discount + Vendor Store Commission:**
   - Pre-discount `items_subtotal_minor` = £50.00 (`5000`), Fresh Go Discount = £10.00 (`1000`), Store Commission Rate = 20%.
   - Store Commission = `round(5000 * 0.20) = 1000` (£10.00); **Store Net Share = £40.00 (`4000`)** (unaffected by £10.00 discount).

---

## 35. Known Issues, Risks & Implementation Gaps

1. **Customer Cancellation Wallet Auto-Release Column Mismatch (`app/Services/BookingCancellationService.php:121-126`):**
   - Checks `empty($locked->store_id)`, whereas `bookings` uses `assigned_store_id`.
2. **PayPal Initial Payment Route Missing (`app/Http/Controllers/BookingAddressController.php:2677`):**
   - Redirects to `route('booking.paypal.create', ...)` which is not defined in `routes/web.php`.
3. **`MyIncomeReportService.php` Schema Mismatches (`app/Services/MyIncomeReportService.php`):**
   - References non-existent `stripe_fee_minor`, `earning_amount_minor`, `delivery_person_withdrawals`, `store_withdrawals`, `bookings.booking_reference`, and `bookings.status`, causing `dp_cost_minor`, `gateway_fee_minor`, and settled payout summaries to return `0`.
4. **Admin Sidebar Permission & Menu Mismatches (`Modules/Admin/resources/views/shared/nav.blade.php`):**
   - Checks `view-current-account` instead of `view-admin-accounts`; `Hotel Management`, `Booking Schedule`, and `Booking Fee Settings` are in `config/visible_admin.json` but missing from `nav.blade.php`.
5. **Migration Role Name Mismatch (`2026_11_23_000002`, `000004`, `000005`):**
   - Queries `Role::where('name', 'Super Admin')` instead of `'super-admin'` (mitigated by `Gate::before` in `AppServiceProvider`).
6. **`config/auth.php:81,85` Shared `AUTH_MODEL` Env Var:**
   - Both `users` and `admins` providers read `env('AUTH_MODEL', ...)`.

---

## 36. Implementation Status Matrix

| Feature | Status | Notes |
| :--- | :--- | :--- |
| 11-Stage Booking Lifecycle | **IMPLEMENTED** | `Booking::OPERATIONAL_STATUSES` |
| Customer & Admin Cancellation | **IMPLEMENTED** | Minor `store_id` vs `assigned_store_id` check in wallet auto-release |
| Admin Stage Clear + Online Payment Lock | **IMPLEMENTED** | `BookingStageResetService` |
| QR Tag Lifecycle & Auto Store Complete | **IMPLEMENTED** | `LaundryTagService`, `StoreTagVerificationService` |
| Collection & Login OTP | **IMPLEMENTED** | `CollectionOtpService`, `CustomerAuthController` |
| Final Delivery OTP | **NOT IMPLEMENTED** | Not present in `StorePickupDeliveryService` |
| DP Navigation (4 Modes) & Pickup Photos | **IMPLEMENTED** | `disabled`, `external`, `internal`, `both` |
| Customer Wallet & Stripe Initial Payment | **IMPLEMENTED** | `CustomerWalletService`, `StripePaymentController` |
| PayPal Initial Payment | **PARTIALLY IMPLEMENTED** | Redirects to undefined `booking.paypal.create` route |
| Discounts & Fresh Go-Funded Store Protection | **IMPLEMENTED** | `DiscountPricingService`, `StoreEarningsService` |
| Promo Codes | **NOT IMPLEMENTED** | Explicitly returns `422` |
| Admin Current Account | **IMPLEMENTED** | Minor `getMonthlyTrend()` outflow discrepancy |
| Admin My Income Report | **PARTIALLY IMPLEMENTED** | Schema mismatches cause `0` for DP cost & gateway fees |

---

## 37. Source File Reference Index

- **Models:** `app/Models/Booking.php`, `CustomerWallet.php`, `CustomerWalletTransaction.php`, `Discount.php`, `LaundryTag.php`, `BookingPickupPhoto.php`, `BookingStoreEarning.php`, `StoreAccount.php`, `StoreTransaction.php`, `AdminAccountTransaction.php`, `Modules/Admin/Models/DeliveryPerson.php`, `Modules/Admin/Models/Store.php`.
- **Services:** `app/Services/BookingCancellationService.php`, `BookingStageResetService.php`, `CustomerWalletService.php`, `DiscountPricingService.php`, `CollectionPaymentService.php`, `StoreEarningsService.php`, `StoreHandoverService.php`, `StorePickupDeliveryService.php`, `StoreTagVerificationService.php`, `BookingTagAssignmentService.php`, `BookingFinancialSettlementService.php`, `CurrentAccountReportService.php`, `MyIncomeReportService.php`.
- **Routes:** `routes/web.php`, `routes/store.php`, `routes/delivery_person.php`, `Modules/Admin/routes/web.php`.

---

## 38. Open Questions & Unverified Behavior

- Live production database state, `.env` values, and end-to-end browser execution of every report/checkout edge case were not executed in this documentation pass (findings are verified from static code inspection).

---

## 39. Documentation Revision Information

- **Generated:** 2026-12-14
- **Scope:** Full-repository static analysis of `e:\xampp\htdocs\laundry-app`.
- **Safety:** Documentation-only pass; zero application code, routes, or database records were modified.
