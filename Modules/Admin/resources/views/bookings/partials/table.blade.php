<div class="d-md-none small text-muted mb-2">Swipe horizontally to see all columns &rarr;</div>
<div class="table-responsive ab-table-scroll">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr class="small text-uppercase" style="color: #475569;">
                <th>Booking Ref</th>
                <th>Customer</th>
                <th>Created</th>
                <th>Store</th>
                <th>Collection DP</th>
                <th>Final Delivery DP</th>
                <th>Status</th>
                <th>Payment</th>
                <th class="text-end">Amount</th>
                <th class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bookings as $booking)
                @php
                    $statusLabel = $statusLabels[$booking->booking_status] ?? ucwords(str_replace('_', ' ', (string) $booking->booking_status));
                    $statusStyle = match ($booking->booking_status) {
                        'completed' => 'background:#DCFCE7; color:#166534;',
                        'cancelled' => 'background:#FEE2E2; color:#991B1B;',
                        'on_delivery' => 'background:#DBEAFE; color:#1D4ED8;',
                        'store_complete' => 'background:#EDE9FE; color:#6D28D9;',
                        default => 'background:#FEF3C7; color:#92400E;',
                    };
                    $payStyle = match ($booking->payment_status) {
                        'paid' => 'background:#DCFCE7; color:#166534;',
                        'refunded' => 'background:#F1F5F9; color:#475569;',
                        default => 'background:#FEF3C7; color:#92400E;',
                    };
                    $amountMinor = (int) ($booking->final_amount_minor ?: $booking->estimated_amount_minor);
                @endphp
                <tr class="small">
                    <td class="text-nowrap">
                        <a href="{{ route('admin.bookings.show', $booking) }}" class="fw-bold text-primary text-decoration-none">{{ $booking->reference }}</a>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">{{ $booking->customer_name ?? 'Customer' }}</div>
                        <div class="text-muted" style="font-size: 0.75rem;">{{ $booking->customer_phone ?? $booking->customer_email }}</div>
                    </td>
                    <td class="text-nowrap text-muted">{{ $booking->created_at?->format('d M Y, H:i') }}</td>
                    <td>
                        @if($booking->assignedStore)
                            <span class="fw-semibold text-dark">{{ $booking->assignedStore->name }}</span>
                        @else
                            <span class="badge bg-light text-muted border">Unassigned</span>
                        @endif
                    </td>
                    <td>
                        @if($booking->currentCollectionAssignment?->deliveryPerson)
                            <span>{{ $booking->currentCollectionAssignment->deliveryPerson->full_name }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($booking->currentFinalDeliveryAssignment?->deliveryPerson)
                            <span>{{ $booking->currentFinalDeliveryAssignment->deliveryPerson->full_name }}</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        <span class="badge rounded-pill px-2 py-1" style="{{ $statusStyle }}">{{ $statusLabel }}</span>
                    </td>
                    <td>
                        <span class="badge rounded-pill px-2 py-1 text-capitalize" style="{{ $payStyle }}">{{ str_replace('_', ' ', (string) $booking->payment_status) }}</span>
                    </td>
                    <td class="text-end fw-bold text-nowrap">
                        {{ $currencyService->formatMinor($amountMinor, $booking->currency ?: 'GBP') }}
                    </td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex gap-1">
                            <button type="button"
                                    class="btn btn-sm btn-outline-secondary py-0 px-2 js-ab-quick-view"
                                    data-url="{{ route('admin.bookings.quick-view', $booking) }}"
                                    title="Quick View">
                                Quick View
                            </button>
                            @if(!in_array($booking->booking_status, ['completed', 'cancelled'], true))
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger py-0 px-2 js-ab-cancel-btn"
                                        data-url="{{ route('admin.bookings.cancel', $booking) }}"
                                        data-ref="{{ $booking->reference }}"
                                        data-currency="{{ $booking->currency ?: 'GBP' }}"
                                        title="Cancel Booking">
                                    Cancel
                                </button>
                            @endif
                            <a href="{{ route('admin.bookings.show', $booking) }}" class="btn btn-sm btn-outline-dark py-0 px-2">Manage</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center py-4 text-muted">
                        No bookings match the selected month and filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($bookings->hasPages())
    <div class="mt-3 ab-pagination">
        {{ $bookings->links() }}
    </div>
@endif
