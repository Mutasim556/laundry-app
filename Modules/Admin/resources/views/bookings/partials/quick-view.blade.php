<div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
        <div class="p-3 rounded-3 bg-light border h-100">
            <div class="small fw-bold text-uppercase text-muted mb-2">Customer &amp; Booking</div>
            <div><strong>Reference:</strong> {{ $booking->reference }}</div>
            <div><strong>Customer:</strong> {{ $booking->customer_name }}</div>
            <div><strong>Phone:</strong> {{ $booking->customer_phone ?: '-' }}</div>
            <div><strong>Email:</strong> {{ $booking->customer_email ?: '-' }}</div>
            <div><strong>Status:</strong> {{ $statusLabels[$booking->booking_status] ?? $booking->booking_status }}</div>
            <div><strong>Payment:</strong> <span class="text-capitalize">{{ str_replace('_', ' ', (string) $booking->payment_status) }}</span> ({{ strtoupper((string) $booking->payment_gateway) }})</div>
        </div>
    </div>
    <div class="col-12 col-md-6">
        <div class="p-3 rounded-3 bg-light border h-100">
            <div class="small fw-bold text-uppercase text-muted mb-2">Assignments &amp; Pricing</div>
            <div><strong>Assigned Store:</strong> {{ $booking->assignedStore?->name ?? 'Unassigned' }}</div>
            <div><strong>Collection Delivery Person:</strong> {{ $booking->currentCollectionAssignment?->deliveryPerson?->full_name ?? 'Unassigned' }}</div>
            <div><strong>Final Delivery Person:</strong> {{ $booking->currentFinalDeliveryAssignment?->deliveryPerson?->full_name ?? 'Unassigned' }}</div>
            <hr class="my-2">
            <div><strong>Original Estimate:</strong> {{ $currencyService->formatMinor((int) $booking->estimated_amount_minor, $booking->currency ?: 'GBP') }}</div>
            <div><strong>Operational Final:</strong> {{ $currencyService->formatMinor((int) ($booking->final_amount_minor ?: $booking->estimated_amount_minor), $booking->currency ?: 'GBP') }}</div>
        </div>
    </div>
</div>

@if($booking->operationalItems->isNotEmpty())
    <div class="mb-3">
        <div class="small fw-bold text-uppercase text-muted mb-2">Operational Service Items</div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead class="table-light">
                    <tr class="small">
                        <th>Service</th>
                        <th>Mode</th>
                        <th class="text-end">Qty / Weight</th>
                        <th class="text-end">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($booking->operationalItems as $item)
                        <tr class="small">
                            <td>{{ $item->service_name }}</td>
                            <td class="text-capitalize">{{ $item->pricing_mode }}</td>
                            <td class="text-end">{{ $item->pricing_mode === 'weight' ? number_format((float) $item->weight_kg, 2) . ' kg' : (int) $item->quantity }}</td>
                            <td class="text-end fw-semibold">{{ $currencyService->formatMinor((int) $item->line_total_minor, $booking->currency ?: 'GBP') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($booking->auditLogs->isNotEmpty())
    <div>
        <div class="small fw-bold text-uppercase text-muted mb-2">Recent Activity Timeline</div>
        <div class="list-group list-group-flush border rounded-3">
            @foreach($booking->auditLogs as $log)
                <div class="list-group-item py-2 px-3 small d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-semibold">{{ $log->action ?? $log->event ?? 'Update' }}</div>
                        @if(!empty($log->notes))
                            <div class="text-muted">{{ $log->notes }}</div>
                        @endif
                    </div>
                    <span class="text-muted text-nowrap" style="font-size: 0.75rem;">{{ $log->created_at?->format('d M Y, H:i') }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif
