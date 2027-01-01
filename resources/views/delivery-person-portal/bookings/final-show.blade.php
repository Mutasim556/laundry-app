@extends('delivery-person-portal.layouts.app')
@section('title', 'Final Delivery ' . $booking->reference)
@section('page_title', 'Final Delivery: ' . $booking->reference)

@section('content')
@php
    $addr = is_array($booking->address_snapshot) ? $booking->address_snapshot : [];
    $schedule = is_array($booking->schedule_snapshot) ? $booking->schedule_snapshot : [];
    $contact = is_array($booking->contact_snapshot) ? $booking->contact_snapshot : [];
    $dpFinalAsg = $job ?? $ctx['final_assignment'] ?? $booking->currentFinalDeliveryAssignment;
    $dpJobStatus = $dpFinalAsg ? $dpFinalAsg->getJobStatusDisplay() : null;
@endphp

<div class="dp-card p-3 mb-3" style="background: linear-gradient(135deg, #FFFFFF 0%, #EFF6FF 100%); border-color: #BFDBFE; border-left: 4px solid #3B82F6;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-info-subtle text-info-emphasis">Final Delivery Assignment</span>
                @if($dpFinalAsg)
                    <span class="small fw-semibold text-muted">{{ $dpFinalAsg->job_code }} ({{ $dpFinalAsg->assignment_reference }})</span>
                @endif
            </div>
            <h5 class="fw-bold mb-0">Booking: {{ $booking->reference }}</h5>
            <div class="small text-muted">From: <strong>{{ $booking->assignedStore?->name ?? 'Assigned Store' }}</strong> &rarr; To: <strong>{{ $booking->customer_name }}</strong> ({{ $booking->customer_phone }})</div>
        </div>
        @if($dpJobStatus)
            <span class="badge rounded-pill px-3 py-2" style="{{ $dpJobStatus['badge_style'] }}">{{ $dpJobStatus['label'] }}</span>
        @else
            <span class="badge bg-primary-subtle text-primary px-3 py-2">{{ \App\Models\Booking::STATUS_LABELS[$booking->booking_status] ?? ucfirst($booking->booking_status) }}</span>
        @endif
    </div>
</div>

@php
    $dpFinalAsg = $ctx['final_assignment'] ?? $booking->currentFinalDeliveryAssignment;
    $dpPickupReq = $booking->latestStorePickupRequest;
    $dpActivePickup = $dpPickupReq && $dpFinalAsg && (int) $dpPickupReq->delivery_assignment_id === (int) $dpFinalAsg->id
        ? $dpPickupReq
        : null;
    $dpExpectedMinor = (int) ($dpFinalAsg?->rate_minor ?? 0) + (int) ($dpFinalAsg?->tip_share_minor ?? 0);
    $dpStore = $booking->assignedStore;
@endphp

<!-- Final Delivery Photos Card -->
@if(($dpActivePickup && $dpActivePickup->status === \App\Models\BookingStorePickupRequest::STATUS_COLLECTED && $booking->booking_status === \App\Models\Booking::STATUS_ON_DELIVERY) || $booking->booking_status === \App\Models\Booking::STATUS_COMPLETED)
<div class="dp-card p-3 mb-3" id="dpFinalDeliveryPhotosCard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width:36px;height:36px;background:#FFF8E5;color:#B45309;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            </span>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h6 class="fw-bold mb-0">Final Delivery Photos</h6>
                    <span class="badge bg-light text-dark border" id="dpFinalPhotoCount">0</span>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Required</span>
                </div>
                <div class="small text-muted">Capture clear photos as proof of laundry delivery to the Customer.</div>
            </div>
        </div>
        @if($booking->booking_status === \App\Models\Booking::STATUS_ON_DELIVERY)
        <div class="d-flex flex-wrap gap-2">
            <label class="btn btn-sm dp-btn-yellow fw-semibold mb-0 d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                <span>Take Photo</span>
                <input type="file" id="dpFinalCameraInput" accept="image/jpeg,image/jpg,image/png,image/webp" capture="environment" class="d-none">
            </label>
            <label class="btn btn-sm btn-outline-dark fw-semibold mb-0 d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                <span>Choose from Gallery</span>
                <input type="file" id="dpFinalGalleryInput" accept="image/jpeg,image/jpg,image/png,image/webp" multiple class="d-none">
            </label>
        </div>
        @endif
    </div>
    <div id="dpFinalPhotoAlert" class="alert d-none small py-2 mb-2"></div>
    <div id="dpFinalPhotoProgress" class="progress d-none mb-2" style="height:6px;"><div class="progress-bar progress-bar-striped progress-bar-animated bg-warning" style="width:100%"></div></div>
    <div id="dpFinalStagingWrap" class="border rounded-3 p-3 mb-3 bg-light d-none">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="fw-bold small text-dark">Ready to Upload</div>
            <button type="button" id="dpFinalUploadBtn" class="btn btn-dark btn-sm fw-semibold px-3">Upload Photos</button>
        </div>
        <div id="dpFinalStagingGrid" class="row g-2"></div>
    </div>
    <div id="dpFinalPhotoGrid" class="row g-2"></div>
</div>
@endif

<!-- Store Pickup & Final Delivery Workflow Card -->
<div class="dp-card p-3 mb-3" style="background: #FFF8E5; border-color: #FDE68A; border-left: 4px solid #FFC629;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h6 class="fw-bold mb-0" style="color: #171717;"><i class="mdi mdi-truck-check-outline text-warning-emphasis me-1"></i>Store Pickup &amp; Final Delivery</h6>
            <div class="small text-muted">
                Store: <strong>{{ $dpStore?->name ?? 'Assigned Store' }}</strong>
                @if($dpStore?->phone) &bull; {{ $dpStore->phone }} @endif
                @if($dpExpectedMinor > 0)
                    &bull; Expected Earning: <strong class="text-success">{{ $currencyService->formatMinor($dpExpectedMinor, $dpFinalAsg?->currency ?? $booking->currency) }}</strong>
                    @if($dpFinalAsg?->earnings_status === 'credited')
                        <span class="badge bg-success-subtle text-success ms-1">Credited</span>
                    @endif
                @endif
            </div>
        </div>
        @if($dpActivePickup)
            <span class="badge rounded-pill px-3 py-1" style="background:#FFFFFF; color:#171717; border:1px solid #FDE68A;">
                {{ $dpActivePickup->getStatusLabel() }}
            </span>
        @endif
    </div>

    @if($booking->booking_status === \App\Models\Booking::STATUS_COMPLETED)
        <div class="p-2 px-3 rounded-3 bg-white border border-success-subtle small text-success fw-semibold">
            <i class="mdi mdi-check-circle me-1"></i>Delivered to Customer &mdash; Booking Completed
            @if($dpActivePickup?->delivered_at)
                ({{ $dpActivePickup->delivered_at->format('d M Y, H:i') }})
            @endif
        </div>
    @elseif($dpActivePickup && $dpActivePickup->status === \App\Models\BookingStorePickupRequest::STATUS_PENDING)
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <form method="POST" action="{{ route('delivery-person.pickup-requests.accept', $dpActivePickup) }}">
                @csrf
                <button type="submit" class="btn btn-sm text-white fw-bold px-3" style="background-color:#16A34A;">Accept Request</button>
            </form>
            <span class="small text-muted">Requested at {{ $dpActivePickup->requested_at?->format('d M Y, H:i') }}</span>
        </div>

        <div class="modal fade" id="dpFinalDeclineModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('delivery-person.pickup-requests.decline', $dpActivePickup) }}" class="modal-content" style="border-radius:16px;">
                    @csrf
                    <div class="modal-header border-0 pb-1">
                        <h6 class="modal-title fw-bold">Decline Store Pickup Request</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body pt-2">
                        <label class="form-label small fw-semibold mb-1">Reason for declining <span class="text-danger">*</span></label>
                        <textarea name="decline_reason" class="form-control form-control-sm" rows="3" required minlength="3" maxlength="500" placeholder="Provide a brief reason..."></textarea>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-danger fw-bold">Submit Decline</button>
                    </div>
                </form>
            </div>
        </div>
    @elseif($dpActivePickup && $dpActivePickup->status === \App\Models\BookingStorePickupRequest::STATUS_ACCEPTED)
        <form method="POST" action="{{ route('delivery-person.bookings.confirm-store-pickup', $booking) }}" class="d-flex flex-wrap gap-2 align-items-center">
            @csrf
            <input type="text" name="notes" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Optional pickup note">
            <button type="submit" class="btn btn-sm text-white fw-bold px-3" style="background-color:#3B82F6;">
                <i class="mdi mdi-package-variant-closed-check me-1"></i>Confirm Collected From Store
            </button>
        </form>
    @elseif($dpActivePickup && $dpActivePickup->status === \App\Models\BookingStorePickupRequest::STATUS_COLLECTED && $booking->booking_status === \App\Models\Booking::STATUS_ON_DELIVERY)
        <form method="POST" action="{{ route('delivery-person.bookings.confirm-delivered', $booking) }}" class="d-flex flex-wrap gap-2 align-items-center" id="dpConfirmDeliveredForm">
            @csrf
            <input type="text" name="proof_of_delivery_notes" class="form-control form-control-sm" style="max-width: 280px;" placeholder="Delivery confirmation / recipient note (optional)">
            <button type="submit" id="dpConfirmDeliveredBtn" class="btn btn-sm text-white fw-bold px-3" style="background-color:#16A34A;" disabled>
                <i class="mdi mdi-check-circle-outline me-1"></i>Confirm Delivered to Customer
            </button>
        </form>
        <div class="small text-warning-emphasis mt-2" id="dpFinalPhotoReqHint">
            <i class="mdi mdi-alert-circle-outline me-1"></i>At least one final delivery photo is required before completing delivery.
        </div>
    @else
        <div class="small text-muted">Awaiting store pickup request from <strong>{{ $dpStore?->name ?? 'Assigned Store' }}</strong>.</div>
    @endif
</div>

@if(($dpActivePickup && $dpActivePickup->status === \App\Models\BookingStorePickupRequest::STATUS_COLLECTED && $booking->booking_status === \App\Models\Booking::STATUS_ON_DELIVERY) || $booking->booking_status === \App\Models\Booking::STATUS_COMPLETED)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const idxUrl = "{{ route('delivery-person.bookings.final-delivery-photos.index', $booking) }}";
    const storeUrl = "{{ route('delivery-person.bookings.final-delivery-photos.store', $booking) }}";
    const delBase = "{{ url('delivery-person/bookings/' . $booking->id . '/final-delivery-photos') }}";
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const grid = document.getElementById('dpFinalPhotoGrid');
    const countEl = document.getElementById('dpFinalPhotoCount');
    const alertEl = document.getElementById('dpFinalPhotoAlert');
    const progEl = document.getElementById('dpFinalPhotoProgress');
    const confirmBtn = document.getElementById('dpConfirmDeliveredBtn');
    const reqHint = document.getElementById('dpFinalPhotoReqHint');
    let uploading = false;
    let photoCount = 0;
    let stagedFiles = [];

    function renderStaged() {
        const wrap = document.getElementById('dpFinalStagingWrap');
        const sGrid = document.getElementById('dpFinalStagingGrid');
        if (!stagedFiles.length) {
            wrap.classList.add('d-none');
            sGrid.innerHTML = '';
            return;
        }
        wrap.classList.remove('d-none');
        sGrid.innerHTML = stagedFiles.map((item, idx) => `
            <div class="col-6 col-sm-4 col-md-3">
                <div class="border rounded-3 p-2 bg-white h-100 d-flex flex-column">
                    <img src="${item.preview}" class="img-fluid rounded-2 w-100 mb-2" style="height:110px;object-fit:cover;" alt="Preview">
                    <div class="fw-semibold small text-truncate">${item.file.name}</div>
                    <div class="text-muted mb-2" style="font-size:11px;">${Math.round(item.file.size / 1024)} KB</div>
                    <input type="text" class="form-control form-control-sm mb-2 dp-staged-note" data-idx="${idx}" value="${item.note}" placeholder="Optional note...">
                    <button type="button" class="btn btn-outline-danger btn-sm w-100 mt-auto dp-remove-staged" data-idx="${idx}">Remove</button>
                </div>
            </div>
        `).join('');
    }

    function stageFiles(files) {
        if (!files || !files.length) return;
        for (const f of files) {
            stagedFiles.push({ file: f, preview: URL.createObjectURL(f), note: '' });
        }
        renderStaged();
    }

    function syncConfirmBtn() {
        if (!confirmBtn) return;
        const ok = photoCount >= 1 && !uploading;
        confirmBtn.disabled = !ok;
        if (reqHint) reqHint.classList.toggle('d-none', photoCount >= 1);
    }

    async function loadPhotos() {
        try {
            const res = await fetch(idxUrl, { headers: { 'Accept': 'application/json' } });
            const d = await res.json();
            if (!res.ok || !d.success) return;
            photoCount = d.count || 0;
            countEl.textContent = photoCount;
            if (!d.photos.length) {
                grid.innerHTML = '<div class="col-12 text-center text-muted small py-3">No final delivery photos uploaded yet.</div>';
            } else {
                grid.innerHTML = d.photos.map(p => `
                    <div class="col-6 col-sm-4 col-md-3">
                        <div class="border rounded-3 p-1 bg-white h-100 d-flex flex-column">
                            <a href="${p.view_url}" target="_blank" class="d-block mb-1">
                                <img src="${p.view_url}" class="img-fluid rounded-2 w-100" style="height:110px;object-fit:cover;" alt="Final delivery photo">
                            </a>
                            <div class="d-flex justify-content-between align-items-center px-1 mt-auto">
                                <span class="text-truncate small text-muted" style="max-width:75%;">${p.original_filename}</span>
                                ${p.can_delete ? `<button type="button" class="btn btn-link text-danger p-0 small dp-del-final-photo" data-id="${p.id}" title="Delete"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></button>` : ''}
                            </div>
                        </div>
                    </div>
                `).join('');
            }
            syncConfirmBtn();
        } catch (e) {}
    }

    async function uploadStaged() {
        if (!stagedFiles.length) return;
        uploading = true;
        syncConfirmBtn();
        alertEl.classList.add('d-none');
        progEl.classList.remove('d-none');
        const fd = new FormData();
        for (const item of stagedFiles) fd.append('photos[]', item.file);
        const firstNote = stagedFiles.find(x => x.note.trim() !== '')?.note || '';
        if (firstNote) fd.append('notes', firstNote);
        try {
            const res = await fetch(storeUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: fd
            });
            const d = await res.json();
            if (!res.ok || !d.success) throw new Error(d.message || 'Upload failed.');
            stagedFiles = [];
            renderStaged();
            await loadPhotos();
        } catch (err) {
            alertEl.className = 'alert alert-danger small py-2 mb-2';
            alertEl.textContent = err.message;
            alertEl.classList.remove('d-none');
        } finally {
            uploading = false;
            progEl.classList.add('d-none');
            syncConfirmBtn();
        }
    }

    document.getElementById('dpFinalCameraInput')?.addEventListener('change', e => { stageFiles(e.target.files); e.target.value = ''; });
    document.getElementById('dpFinalGalleryInput')?.addEventListener('change', e => { stageFiles(e.target.files); e.target.value = ''; });
    document.getElementById('dpFinalUploadBtn')?.addEventListener('click', uploadStaged);

    document.getElementById('dpFinalStagingGrid')?.addEventListener('input', e => {
        const inp = e.target.closest('.dp-staged-note');
        if (inp && stagedFiles[inp.dataset.idx]) stagedFiles[inp.dataset.idx].note = inp.value;
    });

    document.getElementById('dpFinalStagingGrid')?.addEventListener('click', e => {
        const btn = e.target.closest('.dp-remove-staged');
        if (!btn) return;
        stagedFiles.splice(Number(btn.dataset.idx), 1);
        renderStaged();
    });

    grid?.addEventListener('click', async e => {
        const btn = e.target.closest('.dp-del-final-photo');
        if (!btn) return;
        btn.disabled = true;
        try {
            const res = await fetch(`${delBase}/${btn.dataset.id}`, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }
            });
            const d = await res.json();
            if (!res.ok || !d.success) throw new Error(d.message || 'Delete failed.');
            await loadPhotos();
        } catch (err) {
            alertEl.className = 'alert alert-danger small py-2 mb-2';
            alertEl.textContent = err.message;
            alertEl.classList.remove('d-none');
            btn.disabled = false;
        }
    });

    loadPhotos();
});
</script>
@endif

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="dp-card p-3 h-100">
            <h6 class="fw-bold mb-2"><i class="mdi mdi-map-marker-check-outline text-primary me-1"></i>Delivery Destination &amp; Hotel Details</h6>
            @php
                $fullAddress = trim((string) ($addr['selected_address'] ?? implode(' ', array_filter([$addr['address_line_1'] ?? '', $addr['address_line_2'] ?? '']))));
                $collectionTypeRaw = (string) ($addr['hotel_collection_type'] ?? '');
                $collectionTypeLabel = match ($collectionTypeRaw) {
                    'meet_driver' => 'Meet Delivery Person in person',
                    'use_reception' => 'Leave at Hotel Reception',
                    default => ($collectionTypeRaw !== '' ? ucfirst(str_replace('_', ' ', $collectionTypeRaw)) : ''),
                };
            @endphp
            <div class="small mb-2">
                @if($fullAddress !== '')
                    <div><strong>Address:</strong> {{ $fullAddress }}</div>
                @endif
                @if(!empty($addr['city']) || !empty($addr['postcode']))
                    <div><strong>City / Postcode:</strong> {{ $addr['city'] ?? '' }} {{ $addr['postcode'] ?? '' }}</div>
                @endif
                @if(!empty($addr['building']) || !empty($addr['floor']))
                    <div><strong>Building / Floor:</strong> {{ $addr['building'] ?? '' }} {{ $addr['floor'] ?? '' }}</div>
                @endif
                @if(!empty($addr['hotel_name']) || !empty($addr['room_number']) || $collectionTypeLabel !== '')
                    <div class="mt-1 p-2 rounded-2" style="background: #FFF8E5; border: 1px solid #FDE68A;">
                        @if(!empty($addr['hotel_name']) || !empty($addr['room_number']))
                            <div><strong>Hotel / Room:</strong> {{ $addr['hotel_name'] ?? '' }} {{ !empty($addr['room_number']) ? '— Room ' . $addr['room_number'] : '' }}</div>
                        @endif
                        @if($collectionTypeLabel !== '')
                            <div class="mt-1"><strong>Collection Type:</strong> {{ $collectionTypeLabel }}</div>
                        @endif
                    </div>
                @endif
            </div>
            <div class="small text-muted">
                <strong>Delivery Schedule:</strong> {{ $booking->delivery_slot_label ?: ($schedule['delivery_date'] ?? 'Scheduled') }}<br>
                <strong>Assigned Store:</strong> {{ $booking->assignedStore?->name ?? 'Not assigned' }}
            </div>
            @if($booking->activeTagAssignments->isNotEmpty())
                <div class="mt-2 pt-2 border-top small">
                    <div class="fw-semibold text-dark mb-1">Attached Physical Laundry Tags ({{ $booking->activeTagAssignments->count() }}):</div>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($booking->activeTagAssignments as $tagAsg)
                            <span class="badge bg-light text-dark border px-2 py-1">
                                <code>{{ $tagAsg->tag?->tag_code }}</code>
                                @if($tagAsg->package_label) ({{ $tagAsg->package_label }}) @endif
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="dp-card p-3 h-100" style="background-color: #FFF8E5; border-color: #FDE68A;">
            <h6 class="fw-bold mb-2"><i class="mdi mdi-comment-text-outline text-warning-emphasis me-1"></i>Customer Instructions</h6>
            @php
                $additionalAddrDetails = trim((string) ($addr['address_details'] ?? ''));
                $delInstr = trim((string) ($schedule['delivery_instructions'] ?? $addr['delivery_instructions'] ?? ''));
                $accessInstr = trim((string) ($addr['access_instructions'] ?? ''));
                $driverNotes = trim((string) ($schedule['driver_notes'] ?? ''));
                $contactPref = trim((string) ($contact['contact_preference'] ?? ''));
                $hasAnyFinalInstr = $delInstr !== '' || $additionalAddrDetails !== '' || $accessInstr !== '' || $driverNotes !== '' || $contactPref !== '' || !empty($booking->notes);
            @endphp
            <div class="small">
                @if($delInstr !== '')
                    <p class="mb-1"><strong>Final Delivery Instructions:</strong> {{ $delInstr }}</p>
                @endif
                @if($additionalAddrDetails !== '')
                    <p class="mb-1"><strong>Additional Address Instructions:</strong> {{ $additionalAddrDetails }}</p>
                @endif
                @if($driverNotes !== '')
                    <p class="mb-1"><strong>Delivery Person Notes:</strong> {{ $driverNotes }}</p>
                @endif
                @if($accessInstr !== '')
                    <p class="mb-1"><strong>Access Instructions:</strong> {{ $accessInstr }}</p>
                @endif
                @if($contactPref !== '')
                    <p class="mb-1"><strong>Contact Preference:</strong> {{ ucfirst($contactPref) }}</p>
                @endif
                @if(!empty($booking->notes) || !empty($contact['notes']))
                    <p class="mb-0"><strong>Customer Notes:</strong> {{ $booking->notes ?? $contact['notes'] }}</p>
                @endif
                @if(!$hasAnyFinalInstr)
                    <div class="text-muted">No special delivery instructions recorded.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12">
        @php
            $fpState = $paymentState ?? ['total_minor' => (int) ($booking->final_amount_minor ?? $booking->estimated_amount_minor ?? 0), 'confirmed_paid_minor' => 0, 'outstanding_minor' => 0, 'is_pricing_complete' => false, 'currency' => $booking->currency];
            $fpPricingComplete = (bool) ($fpState['is_pricing_complete'] ?? false);
            $fpPricingLabel = $fpState['pricing']['pricing_status_label'] ?? ($fpPricingComplete ? 'Finalized' : 'Pending');
            $fpGateway = strtolower((string) ($booking->payment_gateway ?? 'cod'));
            $fpGatewayLabel = match ($fpGateway) {
                'stripe' => 'Stripe',
                'paypal' => 'PayPal',
                'cod' => 'Cash on Delivery',
                default => strtoupper($fpGateway),
            };
            $fpPayLabel = $booking->getFinancialPaymentStatusLabel();
            $fpPayBadge = match (strtolower((string) $booking->payment_status)) {
                'paid' => 'bg-success-subtle text-success',
                'partially_paid' => 'bg-info-subtle text-info-emphasis',
                'failed' => 'bg-danger-subtle text-danger',
                default => 'bg-warning-subtle text-warning-emphasis',
            };
        @endphp
        <div class="dp-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="mdi mdi-cash-check text-success me-1"></i>Booking Pricing &amp; Payment Summary</h6>
                <span class="badge {{ $fpPayBadge }}">{{ $fpPayLabel }}</span>
            </div>
            <div class="row g-2 small">
                <div class="col-6 col-md-3">
                    <div class="text-muted">{{ $fpPricingComplete ? 'Final Booking Amount' : 'Estimated Booking Amount' }}</div>
                    <div class="fw-bold text-dark">{{ $currencyService->formatMinor((int) $fpState['total_minor'], $booking->currency) }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Pricing Status</div>
                    <div><span class="badge {{ $fpPricingComplete ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">{{ $fpPricingLabel }}</span></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Confirmed Paid / Advance</div>
                    <div class="fw-bold text-success">{{ $currencyService->formatMinor((int) $fpState['confirmed_paid_minor'], $booking->currency) }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted">Outstanding Balance ({{ $fpGatewayLabel }})</div>
                    <div class="fw-bold text-danger">{{ $currencyService->formatMinor((int) $fpState['outstanding_minor'], $booking->currency) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="dp-card p-3">
            <h6 class="fw-bold mb-2">Categories &amp; Items Summary</h6>
            @forelse($categoryGroups ?? [] as $group)
                <div class="border rounded-3 p-2 px-3 mb-2 bg-white">
                    <div class="fw-bold small mb-1">{{ $group['category_name'] }}</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Service / Item</th>
                                    <th>Qty / Weight</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($group['items'] as $item)
                                    <tr>
                                        <td class="fw-semibold">{{ $item->item_name ?: $item->service_name }}</td>
                                        <td>{{ $item->pricing_mode === 'weight' ? number_format((float) $item->weight_kg, 2) . ' kg' : $item->quantity . ' pcs' }}</td>
                                        <td class="text-muted">{{ $item->adjustment_reason ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-muted py-1">No items added yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="text-muted small py-2">No categories or items recorded.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
