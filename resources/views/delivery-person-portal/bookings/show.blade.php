@extends('delivery-person-portal.layouts.app')
@section('title', 'Collection Booking ' . $booking->reference)
@section('page_title', 'Collection: ' . $booking->reference)

@section('content')
@php
    $addr = is_array($booking->address_snapshot) ? $booking->address_snapshot : [];
    $schedule = is_array($booking->schedule_snapshot) ? $booking->schedule_snapshot : [];
    $contact = is_array($booking->contact_snapshot) ? $booking->contact_snapshot : [];
    $colJob = $job ?? $ctx['collection_assignment'] ?? $booking->currentCollectionAssignment;
    $colJobStatus = $colJob ? $colJob->getJobStatusDisplay() : null;
    $finalizationOtpRequired = \Modules\Admin\App\Http\Controllers\BookingOtpSettingController::isOtpRequired();
    $isOtpVerified = ! $finalizationOtpRequired || $booking->collection_otp_verified_at !== null;
    $isPaymentPaid = $paymentState['is_payment_satisfied'];
    $completedStages = $booking->getCompletedOperationalStatuses();
    $isFinalized = in_array(\App\Models\Booking::STATUS_FINALIZED, $completedStages, true);
@endphp

<!-- Header & 4-Step Collection Progress -->
<div class="dp-card p-3 mb-3" style="background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 100%); border-color: #FDE68A; border-left: 4px solid #FFC629;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-warning-subtle text-warning-emphasis">COLLECTION JOB</span>
                @if($colJob)
                    <span class="small fw-semibold text-muted">{{ $colJob->job_code }} ({{ $colJob->assignment_reference }})</span>
                @endif
                @if($colJobStatus)
                    <span class="badge rounded-pill px-2 py-1" style="{{ $colJobStatus['badge_style'] }}">{{ $colJobStatus['label'] }}</span>
                @endif
            </div>
            <h5 class="fw-bold mb-0">Booking: {{ $booking->reference }}</h5>
            <div class="small text-muted">
                From: <strong>{{ $booking->customer_name }}</strong> ({{ $booking->customer_phone }})
                &rarr; To: <strong>{{ $booking->assignedStore?->name ?? 'Assigned Store' }}</strong>
                &bull; Slot: {{ $booking->collection_slot_label ?: ($schedule['collection_date'] ?? '-') }}
            </div>
        </div>
        @php
            $isV2 = $booking->isStoreFinalizationWorkflow();
        @endphp
        <div class="d-flex flex-wrap gap-2">
            @if(!$isV2 && $ctx['can_edit_collection'])
                <a href="{{ route('delivery-person.bookings.edit', $booking) }}" class="btn btn-sm dp-btn-yellow px-3">
                    <i class="mdi mdi-pencil-outline me-1"></i>Edit Booking
                </a>
            @endif
        </div>
    </div>

    @php
        $stepDoneStyle = 'background-color: #DCFCE7; color: #15803D; border: 1px solid #86EFAC;';
        $stepActiveStyle = 'background-color: #FEF3C7; color: #92400E; border: 1px solid #FDE68A;';
        $stepWaitStyle = 'background-color: #F1F5F9; color: #475569; border: 1px solid #CBD5E1;';
    @endphp
    @if($isV2)
        @php
            $v2TagsDone = $booking->activeTagAssignments()->exists();
            $v2PhotosDone = $booking->pickupPhotos()->exists();
            $v2PickupDone = in_array(\App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP, $completedStages, true);
            $v2HandoverReq = $booking->storeHandovers()->exists();
            $v2HandoverAcc = $booking->storeHandovers()->where('status', 'accepted')->exists();
        @endphp
        <div class="row g-2 text-center small">
            <div class="col-6 col-md">
                <div class="p-2 rounded-3 fw-semibold" style="{{ $v2TagsDone ? $stepDoneStyle : $stepActiveStyle }}">
                    @if($v2TagsDone)<i class="mdi mdi-check-circle me-1"></i>@endif 1. QR Tags Attached
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded-3 fw-semibold" style="{{ $v2PhotosDone ? $stepDoneStyle : $stepWaitStyle }}">
                    @if($v2PhotosDone)<i class="mdi mdi-check-circle me-1"></i>@endif 2. Pickup Photos (Optional)
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded-3 fw-semibold" style="{{ $v2PickupDone ? $stepDoneStyle : ($v2TagsDone ? $stepActiveStyle : $stepWaitStyle) }}">
                    @if($v2PickupDone)<i class="mdi mdi-check-circle me-1"></i>@endif 3. Pickup Confirmed
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="p-2 rounded-3 fw-semibold" style="{{ $v2HandoverReq ? $stepDoneStyle : ($v2PickupDone ? $stepActiveStyle : $stepWaitStyle) }}">
                    @if($v2HandoverReq)<i class="mdi mdi-check-circle me-1"></i>@endif 4. Handover Requested
                </div>
            </div>
            <div class="col-12 col-md">
                <div class="p-2 rounded-3 fw-semibold" style="{{ $v2HandoverAcc ? $stepDoneStyle : ($v2HandoverReq ? $stepActiveStyle : $stepWaitStyle) }}">
                    @if($v2HandoverAcc)<i class="mdi mdi-check-circle me-1"></i>@endif 5. Handover Accepted
                </div>
            </div>
        </div>
    @else
    @php
        $step1Done = (bool) $pricingSummary['is_pricing_complete'];
        $step2Done = $isOtpVerified;
        $step3Done = $isPaymentPaid;
        $step4Done = $isFinalized;
    @endphp
    <div class="row g-2 text-center small">
        <div class="col-6 col-md-3">
            <div class="p-2 rounded-3 fw-semibold" style="{{ $step1Done ? $stepDoneStyle : $stepActiveStyle }}">
                @if($step1Done)<i class="mdi mdi-check-circle me-1"></i>@endif 1. Booking Reviewed
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded-3 fw-semibold" style="{{ $step2Done ? $stepDoneStyle : ($step1Done ? $stepActiveStyle : $stepWaitStyle) }}">
                @if($step2Done)<i class="mdi mdi-check-circle me-1"></i>@endif 2. OTP Verified
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded-3 fw-semibold" style="{{ $step3Done ? $stepDoneStyle : ($step2Done ? $stepActiveStyle : $stepWaitStyle) }}">
                @if($step3Done)<i class="mdi mdi-check-circle me-1"></i>@endif 3. Payment Confirmed
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded-3 fw-semibold" style="{{ $step4Done ? $stepDoneStyle : ($step3Done ? $stepActiveStyle : $stepWaitStyle) }}">
                @if($step4Done)<i class="mdi mdi-check-circle me-1"></i>@endif 4. Finalized
            </div>
        </div>
    </div>
    @endif
</div>

<div class="row g-3">
    <!-- Customer Address & Hotel Details -->
    <div class="col-12 col-lg-6">
        <div class="dp-card p-3 h-100">
            <h6 class="fw-bold mb-2"><i class="mdi mdi-map-marker-outline text-warning-emphasis me-1"></i>Collection Address &amp; Hotel Details</h6>
            @php
                $fullAddress = trim((string) ($addr['selected_address'] ?? implode(' ', array_filter([$addr['address_line_1'] ?? '', $addr['address_line_2'] ?? '']))));
                $collectionTypeRaw = (string) ($addr['hotel_collection_type'] ?? '');
                $collectionTypeLabel = match ($collectionTypeRaw) {
                    'meet_driver' => 'Meet Delivery Person in person',
                    'use_reception' => 'Leave at Hotel Reception',
                    default => ($collectionTypeRaw !== '' ? ucfirst(str_replace('_', ' ', $collectionTypeRaw)) : ''),
                };
            @endphp
            <div class="small">
                @if($fullAddress !== '')
                    <div class="mb-1"><strong>Address:</strong> {{ $fullAddress }}</div>
                @endif
                @if(!empty($addr['city']) || !empty($addr['postcode']))
                    <div class="mb-1"><strong>City / Postcode:</strong> {{ $addr['city'] ?? '' }} {{ $addr['postcode'] ?? '' }}</div>
                @endif
                @if(!empty($addr['address_type']) || !empty($addr['collection_mode']))
                    <div class="mb-1"><strong>Location Type:</strong> {{ ucfirst(strtolower((string) ($addr['address_type'] ?: $addr['collection_mode']))) }}</div>
                @endif
                @if(!empty($addr['building']) || !empty($addr['floor']))
                    <div class="mb-1"><strong>Building / Floor:</strong> {{ $addr['building'] ?? '' }} {{ $addr['floor'] ?? '' }}</div>
                @endif
                @if(!empty($addr['hotel_name']) || !empty($addr['room_number']) || $collectionTypeLabel !== '')
                    <div class="mt-2 p-2 rounded-2" style="background: #FFF8E5; border: 1px solid #FDE68A;">
                        @if(!empty($addr['hotel_name']) || !empty($addr['room_number']))
                            <div><strong>Hotel / Room:</strong> {{ $addr['hotel_name'] ?? '' }} {{ !empty($addr['room_number']) ? '— Room ' . $addr['room_number'] : '' }}</div>
                        @endif
                        @if($collectionTypeLabel !== '')
                            <div class="mt-1"><strong>Collection Type:</strong> <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $collectionTypeLabel }}</span></div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- High-Priority Customer Instructions -->
    <div class="col-12 col-lg-6">
        <div class="dp-card p-3 h-100" style="background-color: #FFF8E5; border-color: #FDE68A;">
            <h6 class="fw-bold mb-2"><i class="mdi mdi-comment-alert-outline text-warning-emphasis me-1"></i>CUSTOMER INSTRUCTIONS</h6>
            @php
                $additionalAddrDetails = trim((string) ($addr['address_details'] ?? ''));
                $accessInstr = trim((string) ($addr['access_instructions'] ?? ''));
                $colInstr = trim((string) ($schedule['collection_instructions'] ?? $addr['collection_instructions'] ?? ''));
                $delInstr = trim((string) ($schedule['delivery_instructions'] ?? $addr['delivery_instructions'] ?? ''));
                $driverNotes = trim((string) ($schedule['driver_notes'] ?? ''));
                $serviceInstr = trim((string) ($schedule['service_instructions'] ?? $booking->notes ?? ''));
                $contactPref = trim((string) ($contact['contact_preference'] ?? ''));
                $contactNotes = trim((string) ($contact['notes'] ?? ''));
                $hasAnyInstr = $collectionTypeLabel !== '' || $additionalAddrDetails !== '' || $accessInstr !== '' || $colInstr !== '' || $delInstr !== '' || $driverNotes !== '' || $serviceInstr !== '' || $contactPref !== '' || $contactNotes !== '';
            @endphp
            <div class="small">
                @if($collectionTypeLabel !== '')
                    <p class="mb-1"><strong>Collection Type:</strong> {{ $collectionTypeLabel }}</p>
                @endif
                @if($colInstr !== '')
                    <p class="mb-1"><strong>Collection Instructions:</strong> {{ $colInstr }}</p>
                @endif
                @if($additionalAddrDetails !== '')
                    <p class="mb-1"><strong>Additional Address Instructions:</strong> {{ $additionalAddrDetails }}</p>
                @endif
                @if($driverNotes !== '')
                    <p class="mb-1"><strong>Delivery Person Notes:</strong> {{ $driverNotes }}</p>
                @endif
                @if($serviceInstr !== '')
                    <p class="mb-1"><strong>Laundry / Service Instructions:</strong> {{ $serviceInstr }}</p>
                @endif
                @if($delInstr !== '')
                    <p class="mb-1"><strong>Final Delivery Instructions:</strong> {{ $delInstr }}</p>
                @endif
                @if($accessInstr !== '')
                    <p class="mb-1"><strong>Access Instructions:</strong> {{ $accessInstr }}</p>
                @endif
                @if($contactPref !== '')
                    <p class="mb-1"><strong>Contact Preference:</strong> {{ ucfirst($contactPref) }}</p>
                @endif
                @if($contactNotes !== '')
                    <p class="mb-0"><strong>Contact Notes:</strong> {{ $contactNotes }}</p>
                @endif
                @if(!$hasAnyInstr)
                    <div class="text-muted">No special customer instructions provided.</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Active Operational Services & Categories -->
    <div class="col-12">
        <div class="dp-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0">Services &amp; Operational Items</h6>
                <span class="fw-bold">{{ $currencyService->formatMinor($paymentState['total_minor'], $booking->currency) }} Total</span>
            </div>

            @forelse($categoryGroups ?? [] as $group)
                @php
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
                <div class="border rounded-3 p-3 mb-2 bg-white" style="border-left: 4px solid {{ $borderColor }} !important;">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="fw-bold text-dark">{{ $group['category_name'] }}</span>
                        <span class="badge rounded-pill px-2 py-1" style="font-size: 0.72rem; {{ $badgeStyle }}">{{ $group['origin_badge_label'] ?? 'Selected' }}</span>
                        @if(!empty($group['selected_option_name']))
                            <span class="badge rounded-pill px-2 py-1" style="background-color: #E0F2FE; color: #0369A1; font-size: 0.72rem;">&check; {{ $group['selected_option_name'] }}</span>
                        @endif
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Service / Item</th>
                                    <th>Qty / Weight</th>
                                    <th>Notes</th>
                                    <th class="text-end">Line Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($group['items'] as $item)
                                    <tr>
                                        <td class="fw-semibold">{{ $item->item_name ?: $item->service_name }}</td>
                                        <td>{{ $item->pricing_mode === 'weight' ? number_format((float) $item->weight_kg, 2) . ' kg' : $item->quantity . ' pcs' }}</td>
                                        <td class="text-muted">{{ $item->adjustment_reason ?? '-' }}</td>
                                        <td class="text-end fw-semibold">{{ $currencyService->formatMinor((int) $item->line_total_minor, $booking->currency) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted py-2">No items added yet in this category.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="text-muted small py-2">No operational categories found for this booking.</div>
            @endforelse
        </div>
    </div>

    <!-- Step 2: Collection OTP Verification -->
    @if($ctx['can_manage_otp'] || $isOtpVerified)
        @php
            $otpModeService = app(\App\Services\CustomerLoginOtpSettingService::class);
            $isTestingOtpMode = $otpModeService->isTestingModeActive();
            $testingOtpCode = $otpModeService->getTestOtpCode();
        @endphp
        @if(!$isV2)
        <div class="col-12 {{ $isV2 ? 'col-lg-5 order-2' : 'col-lg-6' }}">
            <div class="dp-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                    <h6 class="fw-bold mb-0"><i class="mdi mdi-shield-check-outline text-primary me-1"></i>Collection Confirmation OTP</h6>
                    @if($isTestingOtpMode && ! $isOtpVerified)
                        <span class="badge rounded-pill text-dark fw-bold" style="background: #FFC629;">Testing OTP Mode</span>
                    @endif
                </div>
                @if($isOtpVerified)
                    <div class="alert alert-success py-2 small mb-0">
                    @if($booking->collection_otp_verified_at)
                        @if($isV2 && !\Modules\Admin\App\Http\Controllers\BookingOtpSettingController::isOtpRequired())
                            <i class="mdi mdi-check-circle me-1"></i>Previously verified at {{ $booking->collection_otp_verified_at->format('d M Y, H:i') }}. OTP is currently not required.
                        @else
                            <i class="mdi mdi-check-circle me-1"></i>OTP Verified at {{ $booking->collection_otp_verified_at->format('d M Y, H:i') }}.
                        @endif
                    @else
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span><i class="mdi mdi-check-circle me-1"></i>Collection OTP verification is disabled by Admin. You can confirm pickup after completing the required collection steps.</span>
                            <form method="POST" action="{{ route('delivery-person.bookings.verify-without-otp', $booking) }}" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-warning btn-sm fw-bold text-dark" style="background-color:#FFC629;border-color:#FFC629;">
                                    Finalize &amp; Verify
                                </button>
                            </form>
                        </div>
                    @endif
                    </div>
                @else
                    @if($isTestingOtpMode)
                        <div class="rounded-3 p-2 mb-3 small" style="background: #FFF3CD; border: 1px solid #FDE68A; color: #78350F;">
                            <strong>Testing Mode Active:</strong> No OTP email will be sent. Click <strong>Send Collection OTP</strong>, then enter predefined testing OTP:
                            <strong class="ms-1" style="color: #BE185D; font-size: 0.95rem;">{{ $testingOtpCode }}</strong>
                        </div>
                    @else
                        <p class="small text-muted mb-2">Send a 6-digit verification code to the customer's verified email, then enter the code they provide.</p>
                    @endif
                    <form method="POST" action="{{ route('delivery-person.bookings.otp.send', $booking) }}" class="mb-3">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary w-100">Send Collection OTP</button>
                    </form>
                    <form method="POST" action="{{ route('delivery-person.bookings.otp.verify', $booking) }}" class="d-flex gap-2">
                        @csrf
                        <input type="text" name="otp_code" maxlength="6" inputmode="numeric" class="form-control form-control-sm" placeholder="{{ $isTestingOtpMode ? 'Enter ' . $testingOtpCode : '6-digit OTP' }}" required>
                        <button type="submit" class="btn btn-sm dp-btn-yellow px-3 text-nowrap">Verify OTP</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
    @endif

    <!-- Step 3: Customer Payment Collection & Finalize -->
    @php
        $selectedGateway = strtolower((string) ($booking->payment_gateway ?? 'cod'));
        $isOnlineMethod = in_array($selectedGateway, ['stripe', 'paypal'], true);
        $selectedGatewayLabel = match ($selectedGateway) {
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'cod' => 'Cash on Delivery',
            default => strtoupper($selectedGateway),
        };
        $financialStatusLabel = $booking->getFinancialPaymentStatusLabel();
        $financialBadgeClass = match (strtolower((string) $booking->payment_status)) {
            'paid' => 'bg-success-subtle text-success',
            'partially_paid' => 'bg-info-subtle text-info-emphasis',
            'failed' => 'bg-danger-subtle text-danger',
            default => 'bg-warning-subtle text-warning-emphasis',
        };
    @endphp
    <div class="col-12 {{ $isV2 ? 'col-lg-5 order-2' : 'col-lg-6' }}">
        <div class="dp-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="mdi mdi-credit-card-outline text-success me-1"></i>{{ $isV2 ? 'Booking Estimate & Initial Payment' : 'Customer Payment' }}</h6>
                <span class="badge {{ $financialBadgeClass }}" id="dpPaymentStatusBadge">
                    {{ $financialStatusLabel }}
                </span>
            </div>

            <div class="small mb-3">
                @php
                    $isPricingFinalized = (bool) ($paymentState['is_pricing_complete'] ?? false);
                    $pricingLabel = $paymentState['pricing']['pricing_status_label'] ?? ($isPricingFinalized ? 'Finalized' : 'Pending');
                @endphp
                <div class="d-flex justify-content-between mb-1">
                    <span>{{ $isPricingFinalized ? 'Final Booking Amount:' : 'Estimated Booking Amount:' }}</span>
                    <strong id="dpTotalAmountText">{{ $currencyService->formatMinor($paymentState['total_minor'], $booking->currency) }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span>Pricing Status:</span>
                    <span class="badge {{ $isPricingFinalized ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}" id="dpPricingStatusBadge">{{ $pricingLabel }}</span>
                </div>
                <div class="d-flex justify-content-between mb-1"><span>Confirmed Paid / Advance:</span><strong class="text-success" id="dpConfirmedPaidText">{{ $currencyService->formatMinor($paymentState['confirmed_paid_minor'], $booking->currency) }}</strong></div>
                @if($isV2 && !$booking->isStoreFinalized())
                    <div class="d-flex justify-content-between border-top pt-1 mt-1 mb-1"><span>Estimated Remaining Balance:</span><strong class="text-warning-emphasis" id="dpOutstandingText">{{ $currencyService->formatMinor($paymentState['outstanding_minor'], $booking->currency) }} (Estimate Only)</strong></div>
                    <div class="small text-muted mb-2">Final payment will be calculated after Store inspection and finalization.</div>
                @else
                    <div class="d-flex justify-content-between border-top pt-1 mt-1 mb-2"><span>Outstanding Balance:</span><strong class="text-danger" id="dpOutstandingText">{{ $currencyService->formatMinor($paymentState['outstanding_minor'], $booking->currency) }}</strong></div>
                @endif
                <div class="d-flex justify-content-between mb-1"><span>Customer Selected Payment Method:</span><strong class="text-dark">{{ $selectedGatewayLabel }}</strong></div>
                @if(!$isV2)
                <div class="d-flex justify-content-between">
                    <span>OTP Verification Status:</span>
                    <strong class="{{ $isOtpVerified ? 'text-success' : 'text-warning-emphasis' }}">
                        {{ $isOtpVerified ? 'Verified' : 'Awaiting OTP Verification' }}
                    </strong>
                </div>
                @endif
            </div>

            @if($isV2)
                <div class="alert alert-info py-2 small mb-2 fw-semibold">
                    Final Amount Status: {{ $booking->isStoreFinalized() ? 'Finalized by Store' : 'Awaiting Store Finalization' }}
                </div>
                @if($ctx['is_collection_assignee'] && !in_array(\App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP, $completedStages, true))
                    @php
                        $v2ReadyForPickup = $v2TagsDone;
                    @endphp
                    <form method="POST" action="{{ route('delivery-person.bookings.mark-picked-up', $booking) }}" class="mt-3 pt-2 border-top">
                        @csrf
                        <button type="submit" id="btnConfirmPickupV2" class="btn btn-sm btn-success w-100 fw-bold py-2" @if(!$v2ReadyForPickup) disabled @endif>
                            <i class="mdi mdi-check-circle me-1"></i>Confirm Pickup
                        </button>
                        <div id="v2PickupHelperText" class="small text-muted mt-1 @if($v2ReadyForPickup) d-none @endif">Attach at least 1 QR Tag before confirming pickup. Pickup Photos are optional.</div>
                    </form>
                @endif
            @else
            @if($isOnlineMethod)
                @if($isFinalized)
                    <div class="alert alert-success py-2 small mb-2 fw-semibold">
                        <i class="mdi mdi-check-decagram me-1"></i>Booking Finalized
                    </div>
                @elseif($isPaymentPaid)
                    <div class="alert alert-success py-2 small mb-2 fw-semibold">
                        <i class="mdi mdi-check-circle me-1"></i>Payment Completed
                    </div>
                @elseif(!$isOtpVerified)
                    <div class="alert alert-warning py-2 small mb-2 fw-semibold">
                        Awaiting OTP Verification
                    </div>
                @elseif(!$paymentState['is_pricing_complete'])
                    <div class="alert alert-warning py-2 small mb-2 fw-semibold">
                        Awaiting Final Amount
                    </div>
                @else
                    <div class="alert alert-info py-2 small mb-2 fw-semibold">
                        OTP Verified &mdash; Awaiting Customer Online Payment
                    </div>
                @endif
            @else
                @if(!$isOtpVerified && !$isFinalized)
                    <div class="alert alert-warning py-2 small mb-2">Verify Collection OTP first to unlock customer payment options.</div>
                @elseif($ctx['can_collect_payment'] && $isOtpVerified && $paymentState['outstanding_minor'] > 0)
                    <ul class="nav nav-pills nav-fill small mb-2" role="tablist">
                        <li class="nav-item"><button class="nav-link active py-1" data-bs-toggle="pill" data-bs-target="#tabCash" type="button">Cash in Hand</button></li>
                        <li class="nav-item"><button class="nav-link py-1" data-bs-toggle="pill" data-bs-target="#tabTransfer" type="button">Online Transfer</button></li>
                    </ul>
                    <div class="tab-content small">
                        <div class="tab-pane fade show active" id="tabCash">
                            <form method="POST" action="{{ route('delivery-person.bookings.payments.cash', $booking) }}">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label mb-1">Cash Amount Received ({{ $booking->currency }})</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ number_format($paymentState['outstanding_minor'] / 100, 2, '.', '') }}" name="amount" value="{{ number_format($paymentState['outstanding_minor'] / 100, 2, '.', '') }}" class="form-control form-control-sm" required>
                                </div>
                                <button type="submit" class="btn btn-sm btn-success w-100">Confirm Physical Cash Received</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="tabTransfer">
                            <form method="POST" action="{{ route('delivery-person.bookings.payments.transfer', $booking) }}">
                                @csrf
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <input type="number" step="0.01" min="0.01" name="amount" value="{{ number_format($paymentState['outstanding_minor'] / 100, 2, '.', '') }}" class="form-control form-control-sm" placeholder="Amount" required>
                                    </div>
                                    <div class="col-6">
                                        <input type="text" name="external_reference" class="form-control form-control-sm" placeholder="Bank Ref #" required>
                                    </div>
                                </div>
                                <input type="text" name="receiving_account" class="form-control form-control-sm mb-2" placeholder="Receiving Business Account" value="Business Bank Account">
                                <button type="submit" class="btn btn-sm btn-outline-primary w-100">Submit Transfer (Awaiting Admin Verification)</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endif

            @if($ctx['can_finalize_collection'] && $isOtpVerified && $isPaymentPaid)
                <form method="POST" action="{{ route('delivery-person.bookings.finalize', $booking) }}" class="mt-3 pt-2 border-top">
                    @csrf
                    <button type="submit" class="btn btn-sm dp-btn-yellow w-100 fw-bold py-2">
                        <i class="mdi mdi-check-decagram me-1"></i>Finalize Collection Booking
                    </button>
                </form>
            @elseif(!$isFinalized && $isOtpVerified && !$isPaymentPaid)
                <div class="mt-2 small text-warning-emphasis fw-semibold">Awaiting Customer Payment before Finalization.</div>
            @endif
            @endif

            @if($ctx['is_collection_assignee'] && $isFinalized && $booking->booking_status === \App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP && !in_array(\App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP, $completedStages, true))
                <form method="POST" action="{{ route('delivery-person.bookings.mark-picked-up', $booking) }}" class="mt-3 pt-2 border-top">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success w-100 fw-bold py-2">
                        <i class="mdi mdi-check-circle me-1"></i>Mark Delivery Man Picked Up Done
                    </button>
                </form>
            @elseif($isFinalized && in_array(\App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP, $completedStages, true))
                <div class="mt-3 pt-2 border-top">
                    <div class="alert alert-success py-2 small mb-0">
                        <i class="mdi mdi-check-circle me-1"></i>Delivery Man Picked Up Marked Done.
                    </div>
                </div>
            @endif
        </div>
    </div>

    @php
        $isPickedUpDone = in_array(\App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP, $completedStages, true);
        $isStoreReceivedDone = in_array(\App\Models\Booking::STATUS_STORE_RECEIVED, $completedStages, true);
        $assignedStore = $booking->currentStoreAssignment?->store ?? $booking->assignedStore;
        $handover = $booking->currentStoreHandover;
        $hStatus = $handover?->status;

        if ($isStoreReceivedDone || $hStatus === \App\Models\BookingStoreHandover::STATUS_ACCEPTED) {
            $handoverBadgeText = 'Accepted';
            $handoverBadgeStyle = 'background-color: #DCFCE7; color: #15803D;';
        } elseif ($hStatus === \App\Models\BookingStoreHandover::STATUS_PENDING) {
            $handoverBadgeText = 'Pending Store Acceptance';
            $handoverBadgeStyle = 'background-color: #FEF3C7; color: #92400E;';
        } elseif ($hStatus === \App\Models\BookingStoreHandover::STATUS_REJECTED) {
            $handoverBadgeText = 'Rejected / Issue Reported';
            $handoverBadgeStyle = 'background-color: #FEE2E2; color: #B91C1C;';
        } else {
            $handoverBadgeText = 'Ready to Request';
            $handoverBadgeStyle = 'background-color: #FFEDD5; color: #9A3412;';
        }
    @endphp

    @if($ctx['is_collection_assignee'] && ($isPickedUpDone || $isV2))
        @php
            $canModifyBookingTags = ($hStatus !== 'accepted' && ! $isStoreReceivedDone && (! $isV2 || ! $isPickedUpDone));
        @endphp
        @php
            $assignment = $assignment ?? $collectionAssignment ?? ($ctx['collection_assignment'] ?? null);
        @endphp
        @if($assignment && $assignment->assignment_type === 'customer_collection' && $booking->collection_picked_up_at === null && $booking->booking_status !== 'cancelled')
            @php
                $arrivedLog = \App\Models\BookingAuditLog::where('booking_id', $booking->id)
                    ->where('action', 'collection_arrived')
                    ->latest('id')
                    ->first();
                $attemptsCountDb = \App\Models\BookingAuditLog::where('booking_id', $booking->id)
                    ->where('action', 'collection_contact_attempt')
                    ->count();
                $colAttemptState = [
                    'arrived_at' => $arrivedLog?->created_at?->toIso8601String(),
                    'attempts' => array_fill(0, $attemptsCountDb, true),
                ];
                $fineSvc = app(\App\Services\DeliveryNoShowFineService::class);
                $reqWaitMin = $fineSvc->getWaitingMinutes();
                $reqContacts = $fineSvc->getMinContactAttempts();
                $existingNoShow = \App\Models\OperationalFineIncident::where('booking_id', $booking->id)
                    ->where('assignment_id', $assignment->id)
                    ->where('fine_type', \App\Models\OperationalFineIncident::FINE_CUST_MISSED_COLLECTION)
                    ->latest('id')
                    ->first();
                $collectionDone = in_array($assignment->status, [
                    \Modules\Admin\Models\DeliveryAssignment::STATUS_PICKED_UP,
                    \Modules\Admin\Models\DeliveryAssignment::STATUS_IN_TRANSIT,
                    \Modules\Admin\Models\DeliveryAssignment::STATUS_HANDED_OVER,
                    \Modules\Admin\Models\DeliveryAssignment::STATUS_COMPLETED,
                ], true) || in_array($booking->booking_status, [
                    \App\Models\Booking::STATUS_DELIVERY_MAN_PICKED_UP,
                    \App\Models\Booking::STATUS_STORE_RECEIVED,
                    \App\Models\Booking::STATUS_STORE_PROCESSING,
                    \App\Models\Booking::STATUS_STORE_COMPLETE,
                    \App\Models\Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP,
                    \App\Models\Booking::STATUS_ON_DELIVERY,
                    \App\Models\Booking::STATUS_COMPLETED,
                ], true);
            @endphp
            <div class="dp-card p-3 p-md-4 mb-4" id="dpCollectionAttemptCard" style="border-left: 4px solid #F59E0B !important;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Customer Collection Attempt</h6>
                        <div class="small text-muted">Record arrival, contact attempts, and report if Customer is unavailable.</div>
                    </div>
                    <span class="badge {{ $existingNoShow ? 'bg-warning text-dark' : (!empty($colAttemptState['arrived_at']) ? 'bg-info text-dark' : 'bg-light text-dark border') }}" id="colAttemptBadge">
                        {{ $existingNoShow ? 'Report Submitted (' . $existingNoShow->incident_reference . ')' : (!empty($colAttemptState['arrived_at']) ? 'Arrived' : 'Not Arrived') }}
                    </span>
                </div>

                @if($existingNoShow)
                    <div class="alert alert-warning small mb-0">
                        <strong>Customer Not Available — Report Submitted</strong> ({{ $existingNoShow->incident_reference }}). Status: <strong>Awaiting Admin Review</strong>.
                    </div>
                @elseif($collectionDone)
                    <div class="alert alert-success small mb-0">
                        <strong>Collection Completed</strong> — Customer Collection Attempt actions are disabled.
                    </div>
                @else
                    <div class="row g-2 small mb-3">
                        <div class="col-6 col-md-4"><strong>Arrival:</strong> <span id="colArrivedAtText">{{ !empty($colAttemptState['arrived_at']) ? \Carbon\Carbon::parse($colAttemptState['arrived_at'])->format('H:i') : 'Not yet' }}</span></div>
                        <div class="col-6 col-md-4"><strong>Waiting Policy:</strong> {{ $reqWaitMin }} min</div>
                        <div class="col-6 col-md-4"><strong>Contact Attempts:</strong> <span id="colAttemptsCount">{{ count($colAttemptState['attempts'] ?? []) }}</span> / {{ $reqContacts }}</div>
                    </div>

                    <div id="colAttemptAlert" class="alert d-none small py-2 mb-3"></div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="dpMarkArrivedBtn" class="btn btn-dark btn-sm fw-semibold" {{ !empty($colAttemptState['arrived_at']) ? 'disabled' : '' }}>
                            Mark as Arrived
                        </button>
                        @if($booking->customer_phone)
                            <a href="tel:{{ $booking->customer_phone }}" class="btn btn-outline-dark btn-sm fw-semibold">Call Customer</a>
                        @endif
                        <button type="button" id="dpRecordContactBtn" class="btn btn-outline-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#dpContactAttemptModal">
                            Record Contact Attempt
                        </button>
                        <button type="button" id="dpCustUnavailableBtn" class="btn btn-outline-danger btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#dpCustomerUnavailableModal">
                            Customer Not Available
                        </button>
                    </div>
                @endif
            </div>

            {{-- Record Contact Attempt Modal --}}
            <div class="modal fade" id="dpContactAttemptModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow rounded-4">
                        <div class="modal-header border-bottom"><h6 class="modal-title fw-bold">Record Contact Attempt</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body small">
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Method</label>
                                <select id="dpContactMethod" class="form-select form-select-sm"><option value="Phone Call">Phone Call</option><option value="SMS">SMS</option><option value="Other">Other</option></select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Outcome</label>
                                <select id="dpContactOutcome" class="form-select form-select-sm"><option value="No Answer">No Answer</option><option value="Busy">Busy</option><option value="Number Unreachable">Number Unreachable</option><option value="Customer Responded">Customer Responded</option></select>
                            </div>
                            <div>
                                <label class="form-label fw-semibold">Note (Optional)</label>
                                <input type="text" id="dpContactNote" class="form-control form-control-sm" placeholder="Optional note...">
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" id="dpSaveContactBtn" class="btn btn-dark btn-sm fw-semibold">Save Attempt</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Report Customer Not Available Modal --}}
            <div class="modal fade" id="dpCustomerUnavailableModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow rounded-4">
                        <div class="modal-header border-bottom" style="background:#FFF8E5;"><h6 class="modal-title fw-bold">Report Customer Not Available</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body small">
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label>
                                <select id="dpNoShowReason" class="form-select form-select-sm">
                                    <option value="Customer Did Not Answer">Customer Did Not Answer</option>
                                    <option value="Customer Not at Address">Customer Not at Address</option>
                                    <option value="Unable to Contact Customer">Unable to Contact Customer</option>
                                    <option value="Address Access Issue">Address Access Issue</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold">Notes (Optional)</label>
                                <textarea id="dpNoShowNotes" class="form-control form-control-sm" rows="2"></textarea>
                            </div>
                            <div id="dpNoShowErr" class="alert alert-danger small py-2 d-none mb-0"></div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" id="dpSubmitNoShowBtn" class="btn btn-danger btn-sm fw-semibold">Submit No-Show Report</button>
                        </div>
                    </div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function () {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const alertBox = document.getElementById('colAttemptAlert');
                const showColAlert = (msg, type = 'success') => {
                    if (!alertBox) return;
                    alertBox.className = `alert alert-${type} small py-2 mb-3`;
                    alertBox.textContent = msg;
                    alertBox.classList.remove('d-none');
                };

                const arriveBtn = document.getElementById('dpMarkArrivedBtn');
                if (arriveBtn) {
                    arriveBtn.addEventListener('click', async () => {
                        arriveBtn.disabled = true;
                        try {
                            const res = await fetch("{{ route('delivery-person.collection-jobs.arrive', $assignment) }}", {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({})
                            });
                            const d = await res.json();
                            if (!res.ok || !d.success) throw new Error(d.message || 'Failed.');
                            document.getElementById('colArrivedAtText').textContent = 'Just now';
                            document.getElementById('colAttemptBadge').textContent = 'Arrived';
                            showColAlert(d.message, 'success');
                        } catch (e) {
                            showColAlert(e.message, 'danger');
                            arriveBtn.disabled = false;
                        }
                    });
                }

                const saveContactBtn = document.getElementById('dpSaveContactBtn');
                if (saveContactBtn) {
                    saveContactBtn.addEventListener('click', async () => {
                        saveContactBtn.disabled = true;
                        try {
                            const res = await fetch("{{ route('delivery-person.collection-jobs.contact-attempt', $assignment) }}", {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({
                                    method: document.getElementById('dpContactMethod').value,
                                    outcome: document.getElementById('dpContactOutcome').value,
                                    note: document.getElementById('dpContactNote').value.trim()
                                })
                            });
                            const d = await res.json();
                            if (!res.ok || !d.success) throw new Error(d.message || 'Failed.');
                            document.getElementById('colAttemptsCount').textContent = d.attempts_count;
                            const cmEl = document.getElementById('dpContactAttemptModal');
                            if (window.bootstrap && window.bootstrap.Modal) {
                                window.bootstrap.Modal.getInstance(cmEl)?.hide();
                            } else if (window.jQuery) {
                                window.jQuery(cmEl).modal('hide');
                            }
                            showColAlert(d.message, 'success');
                        } catch (e) {
                            const cmEl = document.getElementById('dpContactAttemptModal');
                            if (window.bootstrap && window.bootstrap.Modal) {
                                window.bootstrap.Modal.getInstance(cmEl)?.hide();
                            } else if (window.jQuery) {
                                window.jQuery(cmEl).modal('hide');
                            }
                            showColAlert(e.message, 'danger');
                        } finally {
                            saveContactBtn.disabled = false;
                        }
                    });
                }

                const submitNoShowBtn = document.getElementById('dpSubmitNoShowBtn');
                if (submitNoShowBtn) {
                    submitNoShowBtn.addEventListener('click', async () => {
                        const err = document.getElementById('dpNoShowErr');
                        err.classList.add('d-none');
                        submitNoShowBtn.disabled = true;
                        try {
                            const res = await fetch("{{ route('delivery-person.collection-jobs.customer-unavailable', $assignment) }}", {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({
                                    reason: document.getElementById('dpNoShowReason').value,
                                    notes: document.getElementById('dpNoShowNotes').value.trim()
                                })
                            });
                            const d = await res.json();
                            if (!res.ok || !d.success) throw new Error(d.message || 'Failed.');
                            window.location.reload();
                        } catch (e) {
                            err.textContent = e.message;
                            err.classList.remove('d-none');
                            submitNoShowBtn.disabled = false;
                        }
                    });
                }
            });
            </script>
        @endif

        @include('delivery-person-portal.bookings.partials.store-navigation', ['booking' => $booking])
        @if(false && ($booking->assignedStore ?? $booking->store) !== null && !empty($ctx['is_collection_assignee']) && $booking->booking_status !== 'cancelled')
            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
            <div class="dp-card p-3 p-md-4 mb-4" id="dpStoreNavCard">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width:36px;height:36px;background:#EFF6FF;border:1px solid #BFDBFE;color:#1D4ED8;">
                            <i class="mdi mdi-map-marker-radius fs-5"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Store Location &amp; Navigation</h6>
                            <div class="small text-muted">View directions to the Store assigned to this booking.</div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="dpViewRouteBtn" class="btn btn-outline-dark btn-sm fw-semibold">
                            <i class="mdi mdi-crosshairs-gps me-1"></i> View Route
                        </button>
                        @php
                            $navStore = $booking->assignedStore ?? $booking->store;
                            $navDest = ($navStore && isset($navStore->latitude, $navStore->longitude) && is_numeric($navStore->latitude) && is_numeric($navStore->longitude))
                                ? $navStore->latitude . ',' . $navStore->longitude
                                : implode(', ', array_filter([$navStore->address ?? $navStore->street_address ?? null, $navStore->city ?? null, $navStore->postcode ?? null, $navStore->country ?? null]));
                            $initialMapsUrl = $navDest !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($navDest) . '&travelmode=driving' : '#';
                        @endphp
                        <a href="{{ $initialMapsUrl }}" id="dpStartNavBtn" target="_blank" rel="noopener" class="btn btn-warning btn-sm fw-bold text-dark {{ $navDest === '' ? 'd-none' : '' }}" style="background:#FFC629;border-color:#FFC629;">
                            <i class="mdi mdi-navigation me-1"></i> Start Navigation
                        </a>
                    </div>
                </div>

                <div id="dpStoreNavInfo" class="p-3 rounded-3 bg-light border mb-3 small">
                    <div class="text-muted">Loading assigned Store location...</div>
                </div>

                <div id="dpStoreMap" class="rounded-3 border d-none" style="height:260px;width:100%;z-index:1;"></div>
                <div id="dpStoreNavStatus" class="small text-muted mt-2 d-none"></div>
            </div>

            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js">    @if($isV2)
    (function () {
        var container = document.getElementById('dpAssignedTagsContainer');
        var btn = document.getElementById('btnConfirmPickupV2');
        var helper = document.getElementById('v2PickupHelperText');
        if (!container || !btn) return;
        function syncPickupBtn() {
            var hasTags = container.textContent.trim() !== '' && container.textContent.indexOf('No physical laundry tags attached') === -1;
            btn.disabled = !hasTags;
            if (helper) helper.classList.toggle('d-none', hasTags);
        }
        new MutationObserver(syncPickupBtn).observe(container, { childList: true, subtree: true });
    })();
    @endif
</script>
            <script>
            document.addEventListener('DOMContentLoaded', async function () {
                const locUrl = "{{ route('delivery-person.bookings.store-location', $booking) }}";
                const infoBox = document.getElementById('dpStoreNavInfo');
                const mapEl = document.getElementById('dpStoreMap');
                const navBtn = document.getElementById('dpStartNavBtn');
                const routeBtn = document.getElementById('dpViewRouteBtn');
                const statusEl = document.getElementById('dpStoreNavStatus');
                let storeData = null;
                let map = null;

                try {
                    const res = await fetch(locUrl, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    if (!data.available) {
                        infoBox.innerHTML = `<div class="text-danger fw-semibold">${data.message || 'Store location is not available. Please contact Admin.'}</div>`;
                        routeBtn.classList.add('d-none');
                        return;
                    }
                    storeData = data;
                    infoBox.innerHTML = `
                        <div class="fw-bold text-dark fs-6">${data.store_name}</div>
                        <div class="text-muted mt-1">${data.full_address}</div>
                        ${data.phone ? `<div class="text-muted mt-1"><i class="mdi mdi-phone me-1"></i>${data.phone}</div>` : ''}
                    `;
                    navBtn.href = data.google_maps_url;
                    navBtn.classList.remove('d-none');

                    if (data.latitude !== null && data.longitude !== null && window.L) {
                        mapEl.classList.remove('d-none');
                        map = L.map('dpStoreMap').setView([data.latitude, data.longitude], 14);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            attribution: '&copy; OpenStreetMap'
                        }).addTo(map);
                        L.marker([data.latitude, data.longitude]).addTo(map).bindPopup(data.store_name).openPopup();
                    } else if (data.full_address && data.full_address !== 'Address not specified') {
                        mapEl.classList.remove('d-none');
                        mapEl.innerHTML = `<iframe title="Store Location Map" width="100%" height="260" style="border:0;border-radius:10px;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=${encodeURIComponent(data.full_address)}&t=&z=14&ie=UTF8&iwloc=&output=embed"></iframe>`;
                    }
                } catch (e) {
                    infoBox.innerHTML = '<div class="text-danger">Unable to load Store location.</div>';
                }

                routeBtn.addEventListener('click', function () {
                    if (!storeData) return;
                    if (!navigator.geolocation) {
                        statusEl.textContent = 'Geolocation is not supported by your browser. Use Start Navigation to choose a starting point in Google Maps.';
                        statusEl.classList.remove('d-none');
                        return;
                    }
                    statusEl.textContent = 'Requesting your current location...';
                    statusEl.classList.remove('d-none');

                    navigator.geolocation.getCurrentPosition(
                        pos => {
                            const { latitude, longitude } = pos.coords;
                            const dest = (storeData.latitude !== null && storeData.longitude !== null)
                                ? `${storeData.latitude},${storeData.longitude}`
                                : storeData.full_address;
                            navBtn.href = `https://www.google.com/maps/dir/?api=1&origin=${latitude},${longitude}&destination=${encodeURIComponent(dest)}&travelmode=driving`;

                            if (map && storeData.latitude !== null && storeData.longitude !== null) {
                                L.marker([latitude, longitude]).addTo(map).bindPopup('Your Location');
                                const line = L.polyline([[latitude, longitude], [storeData.latitude, storeData.longitude]], { color: '#171717', weight: 4 }).addTo(map);
                                map.fitBounds(line.getBounds(), { padding: [30, 30] });
                            }
                            statusEl.textContent = 'Current location applied. Click Start Navigation for turn-by-turn driving directions.';
                        },
                        () => {
                            statusEl.textContent = 'Location permission denied. You can still click Start Navigation to open Google Maps.';
                        },
                        { enableHighAccuracy: true, timeout: 10000 }
                    );
                });
            });
                @if($isV2)
    (function () {
        var container = document.getElementById('dpAssignedTagsContainer');
        var btn = document.getElementById('btnConfirmPickupV2');
        var helper = document.getElementById('v2PickupHelperText');
        if (!container || !btn) return;
        function syncPickupBtn() {
            var hasTags = container.textContent.trim() !== '' && container.textContent.indexOf('No physical laundry tags attached') === -1;
            btn.disabled = !hasTags;
            if (helper) helper.classList.toggle('d-none', hasTags);
        }
        new MutationObserver(syncPickupBtn).observe(container, { childList: true, subtree: true });
    })();
    @endif
</script>
        @endif

        @php
            $hasPickedUp = $booking->collection_picked_up_at !== null
                || in_array((string) $booking->booking_status, [
                    'picked_up',
                    'delivery_man_picked_up',
                    'store_received',
                    'store_processing',
                    'store_complete',
                    'ready_for_delivery',
                    'out_for_delivery',
                    'completed',
                ], true);
        @endphp
        @if(($hasPickedUp || $isV2) && $booking->booking_status !== \App\Models\Booking::STATUS_CANCELLED)
            <!-- BOOKING PICKUP PHOTOS Section -->
            <div class="dp-card p-3 p-md-4 mb-4" id="dpPickupPhotosCard">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width:36px;height:36px;background:#FFF8E5;border:1px solid #FDE68A;color:#B45309;">
                            <i class="mdi mdi-camera fs-5"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Booking Pickup Photos <span class="badge bg-light text-dark border ms-1" id="pickupPhotoCount">0</span></h6>
                            <div class="small text-muted">Capture clear photos of the laundry collected from the Customer.</div>
                        </div>
                    </div>
                    @if(!empty($ctx['is_collection_assignee']))
                        @php $photosDisabled = !empty($existingNoShow) || !empty($collectionDone); @endphp
                        <div class="d-flex flex-wrap gap-2">
                            <label class="btn btn-warning btn-sm fw-bold text-dark mb-0 {{ $photosDisabled ? 'disabled' : '' }}" style="background:#FFC629;border-color:#FFC629;cursor:{{ $photosDisabled ? 'not-allowed' : 'pointer' }};{{ $photosDisabled ? 'pointer-events:none;opacity:0.55;' : '' }}">
                                <i class="mdi mdi-camera me-1"></i> Take Photo
                                <input type="file" id="pickupCameraInput" accept="image/*" capture="environment" class="d-none" {{ $photosDisabled ? 'disabled' : '' }}>
                            </label>
                            <label class="btn btn-outline-dark btn-sm fw-semibold mb-0 {{ $photosDisabled ? 'disabled' : '' }}" style="cursor:{{ $photosDisabled ? 'not-allowed' : 'pointer' }};{{ $photosDisabled ? 'pointer-events:none;opacity:0.55;' : '' }}">
                                <i class="mdi mdi-image-multiple me-1"></i> Choose from Gallery
                                <input type="file" id="pickupGalleryInput" accept="image/*" multiple class="d-none" {{ $photosDisabled ? 'disabled' : '' }}>
                            </label>
                        </div>
                    @endif
                </div>

                {{-- Client-Side Staged Previews --}}
                <div id="pickupStagedWrapper" class="d-none mb-3 p-3 rounded-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-dark">Ready to Upload</span>
                        <button type="button" id="uploadPickupPhotosBtn" class="btn btn-dark btn-sm fw-semibold" style="color:#FFC629;">
                            <span id="uploadPhotosSpinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
                            Upload Photos
                        </button>
                    </div>
                    <div id="pickupStagedGrid" class="row g-2"></div>
                </div>

                <div id="pickupPhotosAlert" class="alert d-none small py-2 mb-3" role="alert"></div>

                {{-- Uploaded Photos Gallery --}}
                <div id="pickupGalleryGrid" class="row g-2">
                    <div class="col-12 text-center text-muted small py-3">Loading pickup photos...</div>
                </div>
            </div>

            {{-- Full-Size Photo Preview Modal --}}
            <div class="modal fade" id="pickupPhotoPreviewModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header border-bottom-0 pb-0">
                            <h6 class="modal-title fw-bold" id="pickupPreviewTitle">Pickup Photo</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center">
                            <img id="pickupPreviewImg" src="" alt="Pickup Photo" class="img-fluid rounded-3" style="max-height:70vh;">
                            <div id="pickupPreviewMeta" class="small text-muted mt-2"></div>
                        </div>
                    </div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function () {
                const indexUrl = "{{ route('delivery-person.bookings.pickup-photos.index', $booking) }}";
                const storeUrl = "{{ route('delivery-person.bookings.pickup-photos.store', $booking) }}";
                const baseDeleteUrl = "{{ url('/delivery-person/bookings/' . $booking->id . '/pickup-photos') }}";
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

                const camInput = document.getElementById('pickupCameraInput');
                const galInput = document.getElementById('pickupGalleryInput');
                const stagedWrap = document.getElementById('pickupStagedWrapper');
                const stagedGrid = document.getElementById('pickupStagedGrid');
                const uploadBtn = document.getElementById('uploadPickupPhotosBtn');
                const uploadSpin = document.getElementById('uploadPhotosSpinner');
                const alertBox = document.getElementById('pickupPhotosAlert');
                const galleryGrid = document.getElementById('pickupGalleryGrid');
                const countBadge = document.getElementById('pickupPhotoCount');

                let stagedFiles = [];

                function showAlert(msg, type = 'success') {
                    alertBox.className = `alert alert-${type} small py-2 mb-3`;
                    alertBox.textContent = msg;
                    alertBox.classList.remove('d-none');
                }

                function addFiles(fileList) {
                    Array.from(fileList).forEach(file => {
                        if (!file.type.startsWith('image/')) return;
                        stagedFiles.push({ file, note: '' });
                    });
                    renderStaged();
                }

                function renderStaged() {
                    if (!stagedFiles.length) {
                        stagedWrap.classList.add('d-none');
                        stagedGrid.innerHTML = '';
                        return;
                    }
                    stagedWrap.classList.remove('d-none');
                    stagedGrid.innerHTML = '';
                    stagedFiles.forEach((item, idx) => {
                        const col = document.createElement('div');
                        col.className = 'col-6 col-md-4';
                        const url = URL.createObjectURL(item.file);
                        const kb = Math.round(item.file.size / 1024);
                        col.innerHTML = `
                            <div class="card border h-100">
                                <img src="${url}" class="card-img-top" style="height:110px;object-fit:cover;" alt="Preview">
                                <div class="card-body p-2">
                                    <div class="small text-truncate fw-semibold">${item.file.name}</div>
                                    <div class="text-muted" style="font-size:11px;">${kb} KB</div>
                                    <input type="text" class="form-control form-control-sm mt-1 staged-note-input" data-idx="${idx}" value="${item.note}" placeholder="Optional note...">
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100 mt-1 remove-staged-btn" data-idx="${idx}">Remove</button>
                                </div>
                            </div>
                        `;
                        stagedGrid.appendChild(col);
                    });
                }

                if (camInput) camInput.addEventListener('change', e => { addFiles(e.target.files); e.target.value = ''; });
                if (galInput) galInput.addEventListener('change', e => { addFiles(e.target.files); e.target.value = ''; });

                document.addEventListener('input', e => {
                    if (e.target.classList.contains('staged-note-input')) {
                        stagedFiles[e.target.dataset.idx].note = e.target.value;
                    }
                });

                document.addEventListener('click', e => {
                    const rm = e.target.closest('.remove-staged-btn');
                    if (rm) {
                        stagedFiles.splice(Number(rm.dataset.idx), 1);
                        renderStaged();
                    }
                });

                if (uploadBtn) {
                    uploadBtn.addEventListener('click', async () => {
                        if (!stagedFiles.length) return;
                        uploadBtn.disabled = true;
                        uploadSpin.classList.remove('d-none');
                        alertBox.classList.add('d-none');

                        const fd = new FormData();
                        stagedFiles.forEach((item, i) => {
                            fd.append('photos[]', item.file);
                            fd.append('notes[]', item.note || '');
                        });

                        try {
                            const res = await fetch(storeUrl, {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: fd
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) throw new Error(data.message || 'Upload failed.');
                            stagedFiles = [];
                            renderStaged();
                            showAlert(data.message, 'success');
                            loadGallery();
                        } catch (err) {
                            showAlert(err.message || 'Upload failed.', 'danger');
                        } finally {
                            uploadBtn.disabled = false;
                            uploadSpin.classList.add('d-none');
                        }
                    });
                }

                async function loadGallery() {
                    try {
                        const res = await fetch(indexUrl, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        if (!data.success) return;
                        countBadge.textContent = data.count;
                        if (!data.photos.length) {
                            galleryGrid.innerHTML = '<div class="col-12 text-center text-muted small py-3">No pickup photos uploaded yet.</div>';
                            return;
                        }
                        galleryGrid.innerHTML = data.photos.map(p => `
                            <div class="col-6 col-md-3">
                                <div class="card border h-100">
                                    <img src="${p.url}" loading="lazy" class="card-img-top view-pickup-photo" data-url="${p.url}" data-title="${p.original_filename}" data-meta="Uploaded by ${p.uploaded_by} • ${p.created_at}${p.note ? ' • ' + p.note : ''}" style="height:130px;object-fit:cover;cursor:pointer;" alt="${p.original_filename}">
                                    <div class="card-body p-2">
                                        <div class="small text-muted" style="font-size:11px;">${p.created_at}</div>
                                        ${p.note ? `<div class="small text-dark text-truncate">${p.note}</div>` : ''}
                                        <div class="d-flex gap-1 mt-1">
                                            <button type="button" class="btn btn-outline-dark btn-sm flex-grow-1 view-pickup-photo" data-url="${p.url}" data-title="${p.original_filename}" data-meta="Uploaded by ${p.uploaded_by} • ${p.created_at}${p.note ? ' • ' + p.note : ''}">Preview</button>
                                            ${p.can_delete ? `<button type="button" class="btn btn-outline-danger btn-sm delete-pickup-photo-btn" data-id="${p.id}">Delete</button>` : ''}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `).join('');
                    } catch (e) {
                        galleryGrid.innerHTML = '<div class="col-12 text-center text-danger small py-3">Unable to load pickup photos.</div>';
                    }
                }

                document.addEventListener('click', async e => {
                    const img = e.target.closest('.view-pickup-photo');
                    if (img) {
                        document.getElementById('pickupPreviewImg').src = img.dataset.url;
                        document.getElementById('pickupPreviewTitle').textContent = img.dataset.title;
                        document.getElementById('pickupPreviewMeta').textContent = img.dataset.meta;
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('pickupPhotoPreviewModal')).show();
                        return;
                    }

                    const del = e.target.closest('.delete-pickup-photo-btn');
                    if (del) {
                        del.disabled = true;
                        try {
                            const res = await fetch(`${baseDeleteUrl}/${del.dataset.id}`, {
                                method: 'DELETE',
                                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
                            });
                            const data = await res.json();
                            if (!res.ok || !data.success) throw new Error(data.message || 'Delete failed.');
                            showAlert(data.message, 'success');
                            loadGallery();
                        } catch (err) {
                            showAlert(err.message || 'Delete failed.', 'danger');
                            del.disabled = false;
                        }
                    }
                });

                loadGallery();
            });
                @if($isV2)
    (function () {
        var container = document.getElementById('dpAssignedTagsContainer');
        var btn = document.getElementById('btnConfirmPickupV2');
        var helper = document.getElementById('v2PickupHelperText');
        if (!container || !btn) return;
        function syncPickupBtn() {
            var hasTags = container.textContent.trim() !== '' && container.textContent.indexOf('No physical laundry tags attached') === -1;
            btn.disabled = !hasTags;
            if (helper) helper.classList.toggle('d-none', hasTags);
        }
        new MutationObserver(syncPickupBtn).observe(container, { childList: true, subtree: true });
    })();
    @endif
</script>
        @endif

        <!-- LAUNDRY TAGS Section (Customer-to-Store Physical Packaging Tags) -->
        <div class="col-12" id="dpLaundryTagsSection">
            <div class="dp-card p-3 p-md-4" style="border-color: #FDE68A; background-color: #FFFFFF;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
                              style="width: 34px; height: 34px; background-color: #FFF8E5; color: #171717; border: 1px solid #FDE68A;">
                            <i class="mdi mdi-qrcode"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">LAUNDRY TAGS</h6>
                            <div class="small text-muted" style="font-size: 0.78rem;">Attach one or more allocated Fresh Go QR tags before Store handover.</div>
                        </div>
                    </div>
                    @if($canModifyBookingTags)
                        <button type="button" id="btnOpenDpAssignTagModal" class="btn btn-sm btn-warning fw-semibold"
                                data-url="{{ route('delivery-person.bookings.tags.assign', $booking) }}"
                                {{ !empty($existingNoShow) ? 'disabled' : '' }}>
                            <i class="mdi mdi-qrcode-scan me-1"></i>Assign Laundry Tag
                        </button>
                    @endif
                </div>
                <div id="dpAssignedTagsContainer">
                    @include('delivery-person-portal.bookings.partials.assigned-tags-list', ['booking' => $booking, 'canEditTags' => $canModifyBookingTags])
                </div>
            </div>
        </div>

        @if(!$isV2 || $isPickedUpDone)
        <!-- Store Handover Section (Appears ONLY after Delivery Person Picked Up Done) -->
        <div class="col-12 order-3" id="dpStoreHandoverSection">
            <div class="dp-card p-3 p-md-4" style="border-color: #BFDBFE; background-color: #FFFFFF;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0"
                              style="width: 36px; height: 36px; background-color: #FFF8E5; color: #171717; border: 1px solid #FDE68A;">
                            <i class="mdi mdi-store"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold mb-0 text-dark">Store Handover</h6>
                            <div class="small text-muted" style="font-size: 0.78rem;">Deliver the collected laundry to the assigned store.</div>
                        </div>
                    </div>
                    <span id="dpHandoverStatusBadge" class="badge rounded-pill px-3 py-1" style="font-size: 0.76rem; {{ $handoverBadgeStyle }}">
                        {{ $handoverBadgeText }}
                    </span>
                </div>

                @if(!$assignedStore || $assignedStore->trashed() || $assignedStore->status !== 'active')
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="mdi mdi-alert-outline me-1"></i>No active store is currently assigned to this booking. Please contact an administrator before handing over laundry.
                    </div>
                @else
                    @php
                        $storeAddressFull = implode(', ', array_filter([
                            $assignedStore->address_line_1,
                            $assignedStore->address_line_2,
                            $assignedStore->city,
                            $assignedStore->county_region,
                            $assignedStore->postcode,
                            $assignedStore->country_name,
                        ]));
                    @endphp
                    <div class="p-3 rounded-3 mb-3 small" style="background-color: #F0F7FF; border: 1px solid #BFDBFE;">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <span class="text-muted fw-semibold">Assigned Store</span>
                            <span class="text-muted">Ref: <strong>{{ $booking->reference }}</strong> &bull; Delivery Person: <strong>{{ $person->full_name }}</strong></span>
                        </div>
                        <div class="fs-6 fw-bold text-dark mb-1">{{ $assignedStore->name }}</div>
                        <div class="text-muted mb-2">{{ $storeAddressFull ?: 'Address not provided' }}</div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="badge rounded-pill px-2 py-1" style="background-color: #DBEAFE; color: #1D4ED8;">{{ $assignedStore->postcode ?: 'No Postcode' }}</span>
                            <span class="text-dark fw-semibold"><i class="mdi mdi-phone text-success me-1"></i>{{ $assignedStore->phone ?: 'Public phone not listed' }}</span>
                        </div>
                    </div>

                    <!-- Handover Progress -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 small">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold text-dark me-1">Handover Progress:</span>
                            <span class="badge rounded-pill px-2 py-1" style="background-color: #DCFCE7; color: #15803D;">&check; Picked Up</span>
                            <span class="text-muted">&rarr;</span>
                            <span id="dpProgRequested" class="badge rounded-pill px-2 py-1" style="{{ in_array($hStatus, ['pending', 'accepted'], true) || $isStoreReceivedDone ? 'background-color: #DCFCE7; color: #15803D;' : 'background-color: #FFEDD5; color: #9A3412;' }}">
                                Acceptance Requested
                            </span>
                            <span class="text-muted">&rarr;</span>
                            <span id="dpProgReceived" class="badge rounded-pill px-2 py-1" style="{{ $isStoreReceivedDone || $hStatus === 'accepted' ? 'background-color: #DCFCE7; color: #15803D;' : 'background-color: #F1F5F9; color: #475569;' }}">
                                Store Received
                            </span>
                        </div>
                        <span id="dpHandoverHintText" class="text-muted">
                            @if($isStoreReceivedDone || $hStatus === 'accepted')
                                Store Received Completed
                            @elseif($hStatus === 'pending')
                                Waiting for store acceptance
                            @elseif($hStatus === 'rejected')
                                Issue reported by store
                            @else
                                Waiting for request
                            @endif
                        </span>
                    </div>

                    @if($hStatus === \App\Models\BookingStoreHandover::STATUS_REJECTED && $handover)
                        <div class="alert alert-danger py-2 small mb-3">
                            <strong>Store Issue Reported ({{ $handover->rejected_at?->format('d M Y, H:i') }}):</strong>
                            {{ $handover->rejection_reason }}
                        </div>
                    @endif

                    <div id="dpHandoverAlert" class="alert py-2 small d-none mb-2"></div>

                    @if($isStoreReceivedDone || $hStatus === \App\Models\BookingStoreHandover::STATUS_ACCEPTED)
                        @php
                            $colAsg = $ctx['collection_assignment'] ?? $booking->currentCollectionAssignment;
                            $colBaseMinor = (int) ($colAsg?->rate_minor ?? 0);
                            $colTipMinor = (int) ($colAsg?->tip_share_minor ?? 0);
                            $colTotalEarnedMinor = $colBaseMinor + $colTipMinor;
                            $colCur = $colAsg?->currency ?: $booking->currency;
                        @endphp
                        <div class="p-3 rounded-3 small" style="background-color: #ECFDF5; border: 1px solid #A7F3D0;">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold text-success"><i class="mdi mdi-check-circle me-1"></i>Store Handover Completed</span>
                                <span class="badge rounded-pill px-2 py-1" style="background-color: #16A34A; color: #FFFFFF;">Collection Job Completed</span>
                            </div>
                            <div><strong>Accepted By:</strong> {{ $handover?->acceptedByStoreUser?->name ?? 'Store Staff' }}</div>
                            <div><strong>Accepted At:</strong> {{ $handover?->accepted_at?->format('d M Y, H:i') ?? '-' }}</div>
                            <div><strong>Assigned Store:</strong> {{ $assignedStore->name }}</div>
                            <div><strong>Booking Status:</strong> Store Received Completed</div>
                            @if($colAsg && $colAsg->earnings_status === 'credited')
                                <div class="mt-2 pt-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <span>Credited Collection Earnings (Delivery {{ $currencyService->formatMinor($colBaseMinor, $colCur) }} + Tip {{ $currencyService->formatMinor($colTipMinor, $colCur) }}):</span>
                                    <strong class="text-success fs-6">{{ $currencyService->formatMinor($colTotalEarnedMinor, $colCur) }}</strong>
                                </div>
                            @endif
                        </div>
                    @elseif($hStatus === \App\Models\BookingStoreHandover::STATUS_PENDING)
                        <button type="button" class="btn btn-warning w-100 fw-bold py-2 rounded-pill" disabled>
                            <i class="mdi mdi-clock-outline me-1"></i>Pending Store Acceptance
                        </button>
                    @else
                        <button type="button"
                                id="btnRequestStoreAcceptance"
                                data-url="{{ route('delivery-person.bookings.store-handover', $booking) }}"
                                class="btn btn-dark w-100 fw-bold py-2 rounded-pill">
                            <i class="mdi mdi-send me-1"></i>Request Store Acceptance
                        </button>
                    @endif
                @endif
            </div>
        </div>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
    @if(in_array(strtolower((string) ($booking->payment_gateway ?? '')), ['stripe', 'paypal'], true) && $isOtpVerified && !$isPaymentPaid && !$isFinalized)
    setInterval(function () {
        $.get("{{ route('delivery-person.bookings.payment-status', $booking) }}").done(function (s) {
            if (s && s.is_payment_satisfied) {
                window.location.reload();
            }
        });
    }, 5000);
    @endif

    @if($ctx['is_collection_assignee'] && ($isPickedUpDone || $isV2))
    $(document).on('click', '#btnRequestStoreAcceptance', function () {
        const $btn = $(this);
        if ($btn.prop('disabled')) return;
        $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i>Sending Request...');
        $('#dpHandoverAlert').addClass('d-none').removeClass('alert-success alert-danger');

        $.ajax({
            url: $btn.data('url'),
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            data: { _token: $('meta[name="csrf-token"]').attr('content') },
            success: function (res) {
                $('#dpHandoverStatusBadge')
                    .text('Pending Store Acceptance')
                    .css({ 'background-color': '#FEF3C7', 'color': '#92400E' });
                $('#dpProgRequested').css({ 'background-color': '#DCFCE7', 'color': '#15803D' });
                $('#dpHandoverHintText').text('Waiting for store acceptance');
                $btn.removeClass('btn-dark').addClass('btn-warning').html('<i class="mdi mdi-clock-outline me-1"></i>Pending Store Acceptance');
                $('#dpHandoverAlert').addClass('alert-success').removeClass('d-none').text(res.message || 'Store handover acceptance requested.');
            },
            error: function (xhr) {
                $('#dpHandoverAlert').addClass('alert-danger').removeClass('d-none').text(xhr.responseJSON?.message || 'Unable to send handover request.');
                $btn.prop('disabled', false).html('<i class="mdi mdi-send me-1"></i>Request Store Acceptance');
            }
        });
    });

    $(document).on('click', '#btnOpenDpAssignTagModal', function () {
        window.FreshGoTagScanner.open({
            context: 'dp',
            title: 'Assign Physical Laundry Tag ({{ $booking->reference }})',
            submitLabel: 'Verify & Attach Tag',
            actionUrl: $(this).data('url'),
            onSuccess: function (data) {
                if (data.tags_html) {
                    $('#dpAssignedTagsContainer').html(data.tags_html);
                }
            }
        });
    });

    $(document).on('click', '.js-dp-unassign-tag', function () {
        const $btn = $(this);
        if (!confirm(`Remove tag ${$btn.data('code')} from this booking?`)) return;
        $.ajax({
            url: $btn.data('url'),
            method: 'DELETE',
            headers: { 'Accept': 'application/json' },
            data: { _token: $('meta[name="csrf-token"]').attr('content') },
            success: function (res) {
                if (res.tags_html) {
                    $('#dpAssignedTagsContainer').html(res.tags_html);
                }
            },
            error: function (xhr) {
                alert(xhr.responseJSON?.message || 'Unable to remove tag.');
            }
        });
    });
    @endif
    @if($isV2)
    (function () {
        var container = document.getElementById('dpAssignedTagsContainer');
        var btn = document.getElementById('btnConfirmPickupV2');
        var helper = document.getElementById('v2PickupHelperText');
        if (!container || !btn) return;
        function syncPickupBtn() {
            var hasTags = container.textContent.trim() !== '' && container.textContent.indexOf('No physical laundry tags attached') === -1;
            btn.disabled = !hasTags;
            if (helper) helper.classList.toggle('d-none', hasTags);
        }
        new MutationObserver(syncPickupBtn).observe(container, { childList: true, subtree: true });
    })();
    @endif
</script>
@include('partials.laundry-tag-scanner-modal')
@include('partials.laundry-tag-scanner-script')
@endpush
