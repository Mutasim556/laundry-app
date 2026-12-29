@extends($portalLayout ?? 'delivery-person-portal.layouts.app')
@php
    $rp = $portalRoutePrefix ?? 'delivery-person.bookings';
    $isStoreEditor = $rp === 'store.bookings';
    $storeCommRate = $booking->assignedStore?->commission_rate;
    $storeNetRatio = $storeCommRate !== null ? max(0.0, 1.0 - ((float) $storeCommRate / 100.0)) : null;
    $storeServiceOverrides = ($isStoreEditor && $booking->assigned_store_id)
        ? \App\Models\StoreServicePrice::where('store_id', $booking->assigned_store_id)->get()->keyBy('service_id')
        : collect();
@endphp
@section('title', 'Manage Booking ' . $booking->reference)
@section('page_title', 'Manage Booking ' . $booking->reference)

@push('styles')
<link rel="stylesheet" href="{{ asset('admin/dist/libs/select2/dist/css/select2.min.css') }}">
<style>
    .btn-yellow-add {
        background-color: #FFC629;
        border-color: #FFC629;
        color: #171717;
        font-weight: 600;
        border-radius: 8px;
    }
    .btn-yellow-add:hover, .btn-yellow-add:focus {
        background-color: #f2b718;
        border-color: #f2b718;
        color: #171717;
    }
    .category-group-card {
        background: #FFFFFF;
        border-radius: 12px;
        transition: box-shadow 0.15s ease;
    }
    .select2-container { width: 100% !important; }
    .select2-container--default .select2-selection--single {
        min-height: 36px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        display: flex;
        align-items: center;
        background-color: #FFFFFF;
    }
    .select2-container--default.select2-container--open .select2-selection--single,
    .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #FFC629;
        box-shadow: 0 0 0 0.2rem rgba(255, 198, 41, 0.25);
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        color: #171717;
        font-size: 0.875rem;
        line-height: 34px;
        padding-left: 10px;
        padding-right: 28px;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 34px;
        right: 6px;
    }
</style>
@endpush

@section('content')
@php
    $decimals = $currencyService->decimals($booking->currency);
    $currencyCode = strtoupper($booking->currency ?: $currencyService->code());
    $existingCatIds = collect($categoryGroups)->pluck('category_id')->filter()->map(fn ($id) => (int) $id)->all();
@endphp

<!-- Header matching Admin Booking Edit -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <a href="{{ route($rp . '.show', $booking) }}" class="small text-decoration-none fw-semibold text-primary d-inline-block mb-1">
            &larr; Back to Booking Details
        </a>
        <h4 class="fw-bold mb-0 text-dark">Manage Booking {{ $booking->reference }}</h4>
        @php
            $rawPhone = trim((string) ($booking->customer_phone ?? ''));
            $prefixLen = str_starts_with($rawPhone, '+') ? 5 : 2;
            $displayPhone = $rp === 'store.bookings' && strlen($rawPhone) > ($prefixLen + 3)
                ? substr($rawPhone, 0, $prefixLen) . str_repeat('*', strlen($rawPhone) - $prefixLen - 3) . substr($rawPhone, -3)
                : $rawPhone;
        @endphp
        <div class="small text-muted">
            Customer: {{ $booking->customer_name }} ({{ $displayPhone }}) &bull; Version {{ (int) ($booking->version ?? 1) }}
        </div>
    </div>
    <button type="button" class="btn btn-yellow-add px-3 py-2" data-bs-toggle="modal" data-bs-target="#dpAddCategoryModal">
        + Add Service Category
    </button>
</div>

<!-- Confirmed Customer Snapshot (Immutable) -->
<div class="dp-card p-3 mb-3" style="background-color: #FFF8E5; border-color: #FDE68A;">
    <div class="d-flex flex-wrap align-items-center gap-2 small">
        <span class="fw-bold text-uppercase text-muted" style="font-size: 0.72rem; letter-spacing: 0.04em;">CONFIRMED SNAPSHOT:</span>
        @forelse($booking->services_snapshot ?? [] as $snap)
            <span class="badge bg-white text-dark border px-2 py-1">
                {{ $snap['name'] ?? 'Service Category' }}
                @if(!empty($snap['option_name']))
                    &mdash; <span style="color: #6D28D9;">{{ $snap['option_name'] }}</span>
                @endif
            </span>
        @empty
            <span class="text-muted">No customer snapshot categories</span>
        @endforelse
    </div>
</div>

<!-- Operational Services & Items -->
<form method="POST" action="{{ route($rp . '.update', $booking) }}" id="dpBookingEditForm">
    @csrf
    @method('PUT')

    <div id="dpHiddenInputs"></div>

    <div class="dp-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h6 class="fw-bold mb-0">Operational Services &amp; Items</h6>
            <div class="small text-muted">Select one service per dropdown, click <strong>+ Add</strong>, then click <strong>Save Booking Changes</strong>.</div>
        </div>

        <div id="dpCategoryCardsContainer">
            @foreach($categoryGroups as $group)
                @php
                    $catId = $group['category_id'];
                    $originType = $group['origin_type'] ?? 'unknown';
                    $borderColor = match ($originType) {
                        'customer' => '#FFC629',
                        'delivery_person' => '#16A34A',
                        'admin' => '#3B82F6',
                        default => '#64748B',
                    };
                    $badgeStyle = match ($originType) {
                        'customer' => 'background-color: #EDE9FE; color: #6D28D9;',
                        'delivery_person' => 'background-color: #DCFCE7; color: #15803D;',
                        'admin' => 'background-color: #DBEAFE; color: #1D4ED8;',
                        default => 'background-color: #F1F5F9; color: #475569;',
                    };
                @endphp
                <div class="category-group-card border p-3 mb-3 shadow-sm"
                     data-category-id="{{ $catId }}"
                     data-category-name="{{ $group['category_name'] }}"
                     style="border-left: 4px solid {{ $borderColor }} !important;">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-bold text-dark">{{ $group['category_name'] }}</span>
                            <span class="badge rounded-pill px-2 py-1" style="font-size: 0.72rem; {{ $badgeStyle }}">
                                @if($originType !== 'delivery_person')
                                    <i class="mdi mdi-lock-outline me-1"></i>
                                @endif
                                {{ $group['origin_badge_label'] }}
                            </span>
                            @if(!empty($group['selected_option_name']))
                                <span class="badge rounded-pill px-2 py-1" style="background-color: #E0F2FE; color: #0369A1; font-size: 0.72rem;">
                                    &check; {{ $group['selected_option_name'] }}
                                </span>
                            @endif
                            @if($group['can_remove_category'] && $catId)
                                <button type="button"
                                        class="btn btn-xs btn-outline-danger js-dp-open-remove-cat"
                                        data-category-id="{{ $catId }}"
                                        data-category-name="{{ $group['category_name'] }}">
                                    Remove Category
                                </button>
                            @endif
                        </div>

                        @if($catId && !empty($group['services']))
                            <div class="d-flex align-items-center gap-2 flex-grow-1 flex-lg-grow-0" style="min-width: 260px;">
                                <div class="flex-grow-1">
                                    <select class="form-select form-select-sm js-dp-service-select" data-category-id="{{ $catId }}">
                                        <option value="">Select {{ $group['category_name'] }} service...</option>
                                        @foreach($group['services'] as $svc)
                                            @php
                                                $dpDiscSvc = $dpDiscSvc ?? app(\App\Services\DiscountPricingService::class);
                                                $dpActiveDiscounts = $dpActiveDiscounts ?? $dpDiscSvc->getApplicableDiscountsForBooking($booking);
                                                $optEval = ((int) $svc['price_minor'] > 0 && $dpActiveDiscounts->isNotEmpty())
                                                    ? $dpDiscSvc->evaluateLine([
                                                        'service_id' => $svc['id'],
                                                        'item_category_id' => $catId,
                                                        'item_id' => $svc['item_id'] ?? null,
                                                        'line_subtotal_minor' => (int) $svc['price_minor'],
                                                        'units' => 1.0,
                                                    ], $dpActiveDiscounts, $booking->currency)
                                                    : [];
                                            @endphp
                                            <option value="{{ $svc['id'] }}"
                                                    data-name="{{ $svc['name'] }}"
                                                    data-mode="{{ $svc['pricing_mode'] }}"
                                                    data-unit="{{ $svc['unit_label'] }}"
                                                    data-price-minor="{{ $svc['price_minor'] }}"
                                                    data-price-dec="{{ $svc['price_decimal'] }}"
                                                    data-disc-name="{{ $optEval['discount_name'] ?? '' }}"
                                                    data-disc-type="{{ $optEval['discount_type'] ?? '' }}"
                                                    data-disc-val="{{ $optEval['discount_value'] ?? 0 }}"
                                                    data-disc-scope="{{ $optEval['fixed_scope'] ?? 'per_line' }}">
                                                @if($isStoreEditor)
                                                    @php
                                                        $ovPrice = $storeServiceOverrides->get($svc['id']);
                                                        $effNetMinor = ($ovPrice && $ovPrice->pricing_method === 'fixed' && $ovPrice->fixed_payout_minor !== null)
                                                            ? (int) $ovPrice->fixed_payout_minor
                                                            : ($storeNetRatio !== null ? (int) round(((int) $svc['price_minor']) * $storeNetRatio) : null);
                                                    @endphp
                                                    @if($effNetMinor !== null)
                                                        {{ $svc['name'] }} — Store Gets: {{ $currencyCode }} {{ number_format($effNetMinor / (10 ** $decimals), $decimals, '.', '') }}/{{ $svc['unit_label'] }}
                                                    @else
                                                        {{ $svc['name'] }} (Commission Not Configured)
                                                    @endif
                                                @else
                                                    {{ $svc['name'] }} ({{ $currencyCode }} {{ $svc['price_decimal'] }}/{{ $svc['unit_label'] }})
                                                @endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="button" class="btn btn-sm btn-yellow-add px-3 text-nowrap js-dp-add-service" data-category-id="{{ $catId }}">
                                    + Add
                                </button>
                            </div>
                        @endif
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Actual Service / Item</th>
                                    <th style="width: 110px;">Qty / Weight</th>
                                    <th>Unit</th>
                                    <th style="width: 110px;">{{ $isStoreEditor ? 'Store Net Rate' : 'Unit Price' }}</th>
                                    <th class="text-end">{{ $isStoreEditor ? 'Store Net Earnings' : 'Line Total' }}</th>
                                    <th>Notes / Reason</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="js-dp-items-tbody" data-category-id="{{ $catId }}">
                                @forelse($group['items'] as $item)
                                    @php
                                        $unitMinor = (int) ($item->actual_unit_price_minor ?: $item->catalog_unit_price_minor);
                                        $unitDec = number_format($unitMinor / (10 ** $decimals), $decimals, '.', '');
                                        $dpDiscSvc = $dpDiscSvc ?? app(\App\Services\DiscountPricingService::class);
                                        $dpActiveDiscounts = $dpActiveDiscounts ?? $dpDiscSvc->getApplicableDiscountsForBooking($booking);
                                        $lineDiscMinor = (int) $item->discount_amount_minor;
                                        $lineDiscName = $item->discount_name;
                                        $rawLineMinor = (int) ($item->original_line_total_minor ?? $item->line_total_minor);
                                        if ($rawLineMinor <= 0 && $unitMinor > 0) {
                                            $rawLineMinor = $item->pricing_mode === 'weight'
                                                ? (int) round(((float) ($item->weight_kg ?: 1)) * $unitMinor)
                                                : (int) ($unitMinor * max(1, (int) $item->quantity));
                                        }
                                        if ($lineDiscMinor <= 0 && $rawLineMinor > 0 && $dpActiveDiscounts->isNotEmpty()) {
                                            $liveEval = $dpDiscSvc->evaluateLine([
                                                'service_id' => $item->service_id,
                                                'item_category_id' => $item->item_category_id,
                                                'item_id' => $item->item_id,
                                                'line_subtotal_minor' => $rawLineMinor,
                                                'units' => $item->pricing_mode === 'weight' ? max(1.0, (float) ($item->weight_kg ?: 1)) : max(1, (int) $item->quantity),
                                            ], $dpActiveDiscounts, $booking->currency);
                                            $lineDiscMinor = (int) ($liveEval['discount_amount_minor'] ?? 0);
                                            $lineDiscName = $liveEval['discount_name'] ?? null;
                                        }
                                    @endphp
                                    <tr data-existing-item-id="{{ $item->id }}">
                                        <td class="fw-semibold text-dark">
                                            {{ $item->item_name ?: $item->service_name }}
                                            @if(!$isStoreEditor && $lineDiscMinor > 0)
                                                @php
                                                    $bDiscType = $liveEval['discount_type'] ?? $item->discount_type ?? 'fixed';
                                                    $bDiscVal = (float) ($liveEval['discount_value'] ?? $item->discount_value ?? 0);
                                                    $bKindLabel = $bDiscType === 'percentage'
                                                        ? (rtrim(rtrim(number_format($bDiscVal, 2, '.', ''), '0'), '.') . '%')
                                                        : ('Flat ' . $currencyService->formatMinor($lineDiscMinor, $booking->currency));
                                                @endphp
                                                <span class="badge rounded-pill text-dark ms-1" style="background: #FFC629; font-size: 0.68rem;">
                                                    {{ $lineDiscName ?? 'Discount' }} ({{ $bKindLabel }})
                                                </span>
                                            @endif
                                            <input type="hidden" name="items[{{ $item->id }}][id]" value="{{ $item->id }}">
                                        </td>
                                        <td>
                                            @if($item->pricing_mode === 'weight')
                                                <input type="number" step="0.01" min="0" name="items[{{ $item->id }}][weight_kg]" value="{{ $item->weight_kg }}" class="form-control form-control-sm js-dp-qty-input" data-unit-minor="{{ $unitMinor }}" data-service-id="{{ $item->service_id }}" data-disc-minor="{{ $lineDiscMinor }}" data-disc-type="{{ $liveEval['discount_type'] ?? $item->discount_type ?? '' }}" data-disc-val="{{ $liveEval['discount_value'] ?? $item->discount_value ?? 0 }}" data-disc-scope="{{ $liveEval['fixed_scope'] ?? 'per_line' }}">
                                            @else
                                                <input type="number" step="1" min="0" name="items[{{ $item->id }}][quantity]" value="{{ $item->quantity }}" class="form-control form-control-sm js-dp-qty-input" data-unit-minor="{{ $unitMinor }}" data-service-id="{{ $item->service_id }}" data-disc-minor="{{ $lineDiscMinor }}" data-disc-type="{{ $liveEval['discount_type'] ?? $item->discount_type ?? '' }}" data-disc-val="{{ $liveEval['discount_value'] ?? $item->discount_value ?? 0 }}" data-disc-scope="{{ $liveEval['fixed_scope'] ?? 'per_line' }}">
                                            @endif
                                        </td>
                                        <td>{{ $item->pricing_mode === 'weight' ? 'kg' : ($item->unit_name ?: 'item') }}</td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $unitDec }}" readonly tabindex="-1">
                                        </td>
                                        <td class="text-end fw-semibold js-dp-line-total">
                                            @if(!$isStoreEditor && $lineDiscMinor > 0)
                                                <del class="text-muted small me-1">{{ $currencyService->formatMinor($rawLineMinor, $booking->currency) }}</del>
                                                <span class="text-success">{{ $currencyService->formatMinor(max(0, $rawLineMinor - $lineDiscMinor), $booking->currency) }}</span>
                                            @else
                                                {{ $currencyService->formatMinor((int) $item->line_total_minor, $booking->currency) }}
                                            @endif
                                        </td>
                                        <td>
                                            <input type="text" name="items[{{ $item->id }}][item_notes]" value="{{ $item->adjustment_reason }}" class="form-control form-control-sm" placeholder="Optional note">
                                        </td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-xs btn-outline-danger js-dp-remove-existing-item" data-item-id="{{ $item->id }}">Remove</button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr class="js-dp-empty-row"><td colspan="7" class="text-muted py-2">No items added yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    @php
        $dpFeesMinor = (int) $booking->service_fee_minor + (int) $booking->collection_delivery_fee_minor + (int) $booking->tip_amount_minor + (int) $booking->tax_minor;
    @endphp
    <div class="dp-card p-3 p-md-4 mb-3" style="background: #FFFDF7; border-color: #FDE68A;">
        @if($isStoreEditor)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="fw-bold mb-1" style="color: #171717;">Your Estimated Store Earnings</h6>
                    <div class="small text-muted">Calculated from actual service prices before Customer discounts, after Fresh Go commission.</div>
                </div>
                @if($storeNetRatio === null)
                    <span class="badge bg-warning-subtle text-warning-emphasis px-3 py-2">Store commission is not configured. Contact Admin.</span>
                @else
                    <div class="fs-4 fw-bold text-success" id="dpSummaryStoreNetEarnings">-</div>
                @endif
            </div>
        @else
            <h6 class="fw-bold mb-2" style="color: #171717;">Booking Price Summary</h6>
            <div class="row g-2 small">
                <div class="col-6 col-md-3">
                    <div class="text-muted">Original Items Subtotal</div>
                    <div class="fw-bold fs-6" id="dpSummaryOriginalSubtotal">-</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Applied Fresh Go Discount</div>
                    <div class="fw-bold fs-6 text-success" id="dpSummaryDiscount">-</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Service &amp; Delivery Fees</div>
                    <div class="fw-bold fs-6" id="dpSummaryFees">{{ $currencyService->formatMinor($dpFeesMinor, $booking->currency) }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Estimated / Final Customer Total</div>
                    <div class="fw-bold fs-6 text-dark" id="dpSummaryFinalTotal">-</div>
                </div>
            </div>
        @endif
    </div>

    <div class="position-sticky bottom-0 bg-white border-top p-3 d-flex justify-content-end gap-2 rounded-3 shadow-sm">
        <a href="{{ route($rp . '.show', $booking) }}" class="btn btn-sm btn-light px-3">Cancel</a>
        <button type="submit" class="btn btn-sm btn-yellow-add px-4">Save Booking Changes</button>
    </div>
</form>

<!-- Add Service Category Modal -->
<div class="modal fade" id="dpAddCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Add Service Category</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <div id="dpAddCategoryError" class="alert alert-danger py-2 d-none"></div>
                <label class="form-label fw-semibold mb-1">Select Service Category</label>
                <select id="dpNewCategorySelect" class="form-select form-select-sm">
                    <option value="">Choose category...</option>
                    @foreach($categories as $cat)
                        @if(!in_array((int) $cat->id, $existingCatIds, true))
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-yellow-add px-3" id="dpConfirmAddCategoryBtn">Add Category</button>
            </div>
        </div>
    </div>
</div>

@if(collect($categoryGroups)->contains('can_remove_category', true))
{{-- Remove Category Confirmation Modal --}}
<div class="modal fade" id="dpRemoveCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Remove Category: <span id="dpRemoveCatName"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <div id="dpRemoveCatError" class="alert alert-danger py-2 d-none"></div>
                <p class="mb-2">This will remove the category and its operational items from the current booking. The original customer snapshot remains unchanged.</p>
                <label class="form-label fw-semibold mb-1">Reason (Optional)</label>
                <input type="text" id="dpRemoveCatReason" class="form-control form-control-sm" placeholder="e.g. Added by mistake">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" id="dpConfirmRemoveCatBtn">Remove Category</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('admin/dist/libs/select2/dist/js/select2.min.js') }}"></script>
<script>
(function () {
    const currencyCode = @json($currencyCode);
    const decimals = @json($decimals);
    let newItemIndex = 0;
    let pendingRemoveCatId = null;

    function initSelect2($el) {
        if ($.fn.select2 && !$el.data('select2')) {
            $el.select2({ width: '100%' });
        }
    }
    $('.js-dp-service-select').each(function () { initSelect2($(this)); });

    const fixedFeesMinor = @json((int) $booking->service_fee_minor + (int) $booking->collection_delivery_fee_minor + (int) $booking->tip_amount_minor + (int) $booking->tax_minor);

    function computeRowAmounts($input) {
        const val = parseFloat($input.val()) || 0;
        const unitMinor = parseInt($input.data('unit-minor'), 10) || 0;
        const lineMinor = Math.round(val * unitMinor);
        const discType = String($input.data('disc-type') || '');
        const discVal = parseFloat($input.data('disc-val')) || 0;
        const discScope = String($input.data('disc-scope') || 'per_line');
        let discMinor = parseInt($input.data('disc-minor'), 10) || 0;
        const pow = Math.pow(10, decimals);

        if (discType === 'percentage' && discVal > 0) {
            discMinor = Math.min(lineMinor, Math.round(lineMinor * (discVal / 100)));
        } else if (discType === 'fixed' && discVal > 0) {
            const fixedMinor = Math.round(discVal * pow);
            discMinor = Math.min(lineMinor, discScope === 'per_unit' ? Math.round(fixedMinor * Math.max(1, val)) : fixedMinor);
        } else {
            discMinor = Math.min(lineMinor, discMinor);
        }
        return { lineMinor, discMinor, netMinor: Math.max(0, lineMinor - discMinor), pow };
    }

    function recalcBookingSummary() {
        const pow = Math.pow(10, decimals);
        let totalGross = 0;
        let totalDisc = 0;
        var storeNetRatio = {{ $storeNetRatio !== null ? $storeNetRatio : 'null' }};
        var storeFixedOverrides = @json($storeServiceOverrides->mapWithKeys(fn($ov, $sid) => $ov->pricing_method === 'fixed' && $ov->fixed_payout_minor !== null ? [(string)$sid => (int)$ov->fixed_payout_minor] : []));
        let totalStoreNet = 0;
        $('.js-dp-qty-input').each(function () {
            if (storeNetRatio !== null || Object.keys(storeFixedOverrides).length > 0) {
                var $inp = $(this);
                var $row = $inp.closest('tr');
                var sid = String($inp.data('service-id') || $row.data('service-id') || '');
                var unitMinor = parseInt($inp.data('unit-minor') || 0, 10);
                var qty = parseFloat($inp.val() || 0);
                if (isNaN(qty) || qty < 0) qty = 0;
                var netUnitMinor = storeFixedOverrides[sid] !== undefined
                    ? storeFixedOverrides[sid]
                    : (storeNetRatio !== null ? Math.round(unitMinor * storeNetRatio) : unitMinor);
                var netLineMinor = Math.round(qty * netUnitMinor);
                totalStoreNet += netLineMinor;
                $row.find('input[readonly]').val((netUnitMinor / pow).toFixed(decimals));
                $row.find('.js-dp-line-total').html('<span class="fw-semibold text-success">' + currencyCode + ' ' + (netLineMinor / pow).toFixed(decimals) + '</span>');
            }
            const amt = computeRowAmounts($(this));
            totalGross += amt.lineMinor;
            totalDisc += amt.discMinor;
        });
        const finalMinor = Math.max(0, totalGross - totalDisc + fixedFeesMinor);
        $('#dpSummaryOriginalSubtotal').text(currencyCode + ' ' + (totalGross / pow).toFixed(decimals));
        if (storeNetRatio !== null || Object.keys(storeFixedOverrides).length > 0) {
            $('#dpSummaryStoreNetEarnings').text(currencyCode + ' ' + (totalStoreNet / pow).toFixed(decimals));
        }
        $('#dpSummaryDiscount').text('-' + currencyCode + ' ' + (totalDisc / pow).toFixed(decimals));
        $('#dpSummaryFinalTotal').text(currencyCode + ' ' + (finalMinor / pow).toFixed(decimals));
    }

    $(document).on('input change', '.js-dp-qty-input', function () {
        const amt = computeRowAmounts($(this));
        const $cell = $(this).closest('tr').find('.js-dp-line-total');
        if (amt.discMinor > 0 && amt.lineMinor > 0) {
            const origFmt = currencyCode + ' ' + (amt.lineMinor / amt.pow).toFixed(decimals);
            const finalFmt = currencyCode + ' ' + (amt.netMinor / amt.pow).toFixed(decimals);
            $cell.html('<del class="text-muted small me-1">' + origFmt + '</del><span class="text-success">' + finalFmt + '</span>');
        } else {
            $cell.text(currencyCode + ' ' + (amt.lineMinor / amt.pow).toFixed(decimals));
        }
        recalcBookingSummary();
    });

    recalcBookingSummary();

    $(document).on('click', '.js-dp-remove-existing-item', function () {
        const itemId = $(this).data('item-id');
        $('#dpHiddenInputs').append('<input type="hidden" name="deleted_item_ids[]" value="' + itemId + '">');
        const $tbody = $(this).closest('tbody');
        $(this).closest('tr').remove();
        if ($tbody.find('tr').length === 0) {
            $tbody.append('<tr class="js-dp-empty-row"><td colspan="7" class="text-muted py-2">No items added yet.</td></tr>');
        }
        recalcBookingSummary();
    });

    $(document).on('click', '.js-dp-remove-new-item', function () {
        const $tbody = $(this).closest('tbody');
        $(this).closest('tr').remove();
        if ($tbody.find('tr').length === 0) {
            $tbody.append('<tr class="js-dp-empty-row"><td colspan="7" class="text-muted py-2">No items added yet.</td></tr>');
        }
        recalcBookingSummary();
    });

    $(document).on('click', '.js-dp-add-service', function () {
        const catId = $(this).data('category-id');
        const $card = $('.category-group-card[data-category-id="' + catId + '"]');
        const $sel = $card.find('.js-dp-service-select');
        const $opt = $sel.find('option:selected');
        const svcId = $sel.val();
        if (!svcId) return;

        const $existingInput = $card.find('.js-dp-items-tbody .js-dp-qty-input[data-service-id="' + svcId + '"]');
        if ($existingInput.length > 0) {
            $existingInput.first().focus();
            alert('This service is already added. Please update its quantity or weight instead.');
            return;
        }

        const name = $opt.data('name');
        const mode = $opt.data('mode');
        const unit = $opt.data('unit');
        const unitMinor = parseInt($opt.data('price-minor'), 10) || 0;
        const unitDec = $opt.data('price-dec');
        const discName = String($opt.data('disc-name') || '');
        const discType = String($opt.data('disc-type') || '');
        const discVal = parseFloat($opt.data('disc-val')) || 0;
        const discScope = String($opt.data('disc-scope') || 'per_line');
        const idx = newItemIndex++;

        const $tbody = $card.find('.js-dp-items-tbody');
        $tbody.find('.js-dp-empty-row').remove();

        const discAttrs = ' data-disc-minor="0" data-disc-type="' + $('<span>').text(discType).html() + '" data-disc-val="' + discVal + '" data-disc-scope="' + $('<span>').text(discScope).html() + '"';
        const qtyInput = mode === 'weight'
            ? '<input type="number" step="0.01" min="0.01" name="new_items[' + idx + '][weight_kg]" value="1.00" class="form-control form-control-sm js-dp-qty-input" data-service-id="' + svcId + '" data-unit-minor="' + unitMinor + '"' + discAttrs + '>'
            : '<input type="number" step="1" min="1" name="new_items[' + idx + '][quantity]" value="1" class="form-control form-control-sm js-dp-qty-input" data-service-id="' + svcId + '" data-unit-minor="' + unitMinor + '"' + discAttrs + '>';

        const kindLabel = discType === 'percentage'
            ? (String(discVal).replace(/\.00$/, '') + '%')
            : ('Flat ' + currencyCode + ' ' + discVal.toFixed(decimals));
        const discBadgeHtml = {{ $isStoreEditor ? 'false' : 'true' }} && discName ? ' <span class="badge rounded-pill text-dark ms-1" style="background: #FFC629; font-size: 0.68rem;">' + $('<span>').text(discName + ' (' + kindLabel + ')').html() + '</span>' : '';
        const rowHtml = '<tr>'
            + '<td class="fw-semibold text-dark">' + $('<span>').text(name).html() + discBadgeHtml
            + '<input type="hidden" name="new_items[' + idx + '][service_id]" value="' + svcId + '"></td>'
            + '<td>' + qtyInput + '</td>'
            + '<td>' + $('<span>').text(unit).html() + '</td>'
            + '<td><input type="text" class="form-control form-control-sm bg-light" value="' + unitDec + '" readonly tabindex="-1"></td>'
            + '<td class="text-end fw-semibold js-dp-line-total">' + currencyCode + ' ' + unitDec + '</td>'
            + '<td><input type="text" name="new_items[' + idx + '][item_notes]" class="form-control form-control-sm" placeholder="Optional note"></td>'
            + '<td class="text-end"><button type="button" class="btn btn-xs btn-outline-danger js-dp-remove-new-item">Remove</button></td>'
            + '</tr>';
        const $newRow = $(rowHtml);
        $tbody.append($newRow);
        $newRow.find('.js-dp-qty-input').trigger('change');
    });

    // Global "+ Add Service Category"
    $('#dpConfirmAddCategoryBtn').on('click', function () {
        const catId = $('#dpNewCategorySelect').val();
        if (!catId) return;
        const $btn = $(this).prop('disabled', true);
        $('#dpAddCategoryError').addClass('d-none');

        $.ajax({
            url: @json(route($rp . '.categories.add', $booking)),
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { category_id: catId },
            success: function (res) {
                location.reload();
            },
            error: function (xhr) {
                $('#dpAddCategoryError').removeClass('d-none').text(xhr.responseJSON?.message || 'Unable to add category.');
                $btn.prop('disabled', false);
            }
        });
    });

    // Remove Delivery Person-added category
    $(document).on('click', '.js-dp-open-remove-cat', function () {
        pendingRemoveCatId = $(this).data('category-id');
        $('#dpRemoveCatName').text($(this).data('category-name'));
        $('#dpRemoveCatError').addClass('d-none');
        $('#dpRemoveCatReason').val('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('dpRemoveCategoryModal')).show();
    });

    $('#dpConfirmRemoveCatBtn').on('click', function () {
        if (!pendingRemoveCatId) return;
        const $btn = $(this).prop('disabled', true);
        const url = @json(route($rp . '.categories.remove', [$booking, '__CAT__'])).replace('__CAT__', pendingRemoveCatId);

        $.ajax({
            url: url,
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { reason: $('#dpRemoveCatReason').val() },
            success: function () {
                location.reload();
            },
            error: function (xhr) {
                $('#dpRemoveCatError').removeClass('d-none').text(xhr.responseJSON?.message || 'Unable to remove category.');
                $btn.prop('disabled', false);
            }
        });
    });
})();
</script>
@endpush
