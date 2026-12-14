@extends('store-portal.layouts.app')

@section('title', 'Edit Laundry Items — ' . $booking->reference)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="fw-bold mb-0">Review &amp; Edit Laundry — {{ $booking->reference }}</h5>
        <div class="small text-muted">Adjust actual services, items, quantities, weights, and notes before finalizing.</div>
    </div>
    <a href="{{ route('store.bookings.show', $booking) }}" class="btn btn-sm btn-outline-secondary">
        <i class="mdi mdi-arrow-left me-1"></i>Back to Booking
    </a>
</div>

<form method="POST" action="{{ route('store.bookings.update', $booking) }}" class="sp-card p-3 p-md-4">
    @csrf
    @method('PUT')

    <div class="table-responsive">
        <table class="table table-sm align-middle" id="spEditItemsTable">
            <thead class="table-light">
                <tr>
                    <th>Service</th>
                    <th>Item</th>
                    <th style="width: 110px;">Qty</th>
                    <th style="width: 120px;">Weight (kg)</th>
                    <th style="width: 130px;">Unit Price ({{ $booking->currency }})</th>
                    <th>Notes</th>
                    <th style="width: 60px;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $idx => $item)
                    <tr>
                        <td>
                            <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $item->id }}">
                            <input type="text" name="items[{{ $idx }}][service_name]" value="{{ $item->service_name }}" class="form-control form-control-sm" required>
                        </td>
                        <td>
                            <input type="text" name="items[{{ $idx }}][item_name]" value="{{ $item->item_name }}" class="form-control form-control-sm" required>
                        </td>
                        <td>
                            <input type="number" min="0" step="1" name="items[{{ $idx }}][quantity]" value="{{ (int) ($item->actual_quantity ?? $item->quantity ?? 1) }}" class="form-control form-control-sm">
                        </td>
                        <td>
                            <input type="number" min="0" step="0.01" name="items[{{ $idx }}][weight]" value="{{ (float) ($item->actual_weight ?? $item->weight ?? 0) }}" class="form-control form-control-sm">
                        </td>
                        <td>
                            <input type="number" min="0" step="0.01" name="items[{{ $idx }}][unit_price]" value="{{ number_format(((int) ($item->actual_unit_price_minor ?: $item->unit_price_minor ?: $item->catalog_unit_price_minor)) / 100, 2, '.', '') }}" class="form-control form-control-sm" required>
                        </td>
                        <td>
                            <input type="text" name="items[{{ $idx }}][notes]" value="{{ $item->notes }}" class="form-control form-control-sm" placeholder="Optional note">
                        </td>
                        <td>
                            <button type="button" class="btn btn-sm btn-outline-danger js-remove-row"><i class="mdi mdi-delete-outline"></i></button>
                        </td>
                    </tr>
                @empty
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <button type="button" id="btnAddSpItemRow" class="btn btn-sm btn-outline-primary">
            <i class="mdi mdi-plus me-1"></i>Add Item
        </button>
        <button type="submit" class="btn btn-sm btn-warning fw-bold text-dark px-4">
            <i class="mdi mdi-content-save me-1"></i>Save Laundry Changes
        </button>
    </div>
</form>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var tbody = document.querySelector('#spEditItemsTable tbody');
    var addBtn = document.getElementById('btnAddSpItemRow');
    var nextIdx = {{ count($items) }};

    if (addBtn && tbody) {
        addBtn.addEventListener('click', function () {
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="text" name="items[' + nextIdx + '][service_name]" value="Wash &amp; Iron" class="form-control form-control-sm" required></td>' +
                '<td><input type="text" name="items[' + nextIdx + '][item_name]" placeholder="Item name" class="form-control form-control-sm" required></td>' +
                '<td><input type="number" min="0" step="1" name="items[' + nextIdx + '][quantity]" value="1" class="form-control form-control-sm"></td>' +
                '<td><input type="number" min="0" step="0.01" name="items[' + nextIdx + '][weight]" value="0" class="form-control form-control-sm"></td>' +
                '<td><input type="number" min="0" step="0.01" name="items[' + nextIdx + '][unit_price]" value="0.00" class="form-control form-control-sm" required></td>' +
                '<td><input type="text" name="items[' + nextIdx + '][notes]" placeholder="Optional note" class="form-control form-control-sm"></td>' +
                '<td><button type="button" class="btn btn-sm btn-outline-danger js-remove-row"><i class="mdi mdi-delete-outline"></i></button></td>';
            tbody.appendChild(tr);
            nextIdx++;
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-remove-row');
        if (btn) btn.closest('tr')?.remove();
    });
});
</script>
@endpush
@endsection
