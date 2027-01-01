@extends('admin::layouts.app')

@section('title', 'Delivery & Collection Fines')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1" style="color:#171717;">Delivery &amp; Collection Fines</h4>
            <p class="text-muted mb-0 small">Manage Delivery Person failure fines and verified Customer missed-collection charges.</p>
        </div>
        <a href="{{ route('admin.delivery-no-show-incidents.index') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold">
            View Incidents Dashboard
        </a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form id="deliveryNoShowFinesForm">
                @csrf
                <div class="d-flex justify-content-between align-items-center p-3 rounded-3 bg-light border mb-4">
                    <div>
                        <label for="dnEnabled" class="fw-semibold mb-0 d-block" style="cursor:pointer;">Enable Delivery &amp; Collection Fines</label>
                        <div class="small text-muted">Enable or disable all three operational fine policies.</div>
                    </div>
                    <div class="form-check form-switch fs-4 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="dnEnabled" {{ $enabled ? 'checked' : '' }}>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="border-left:4px solid #3B82F6 !important;background:#EFF6FF;">
                            <h6 class="fw-bold mb-3">A. Delivery Person Fines</h6>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Collection Failure Fine ({{ $currency }})</label>
                                <input type="number" step="0.01" min="0" id="dpCollection" class="form-control form-control-sm" value="{{ $dpCollection }}" placeholder="Leave blank for Not Configured">
                            </div>
                            <div>
                                <label class="form-label small fw-semibold">Final Delivery Failure Fine ({{ $currency }})</label>
                                <input type="number" step="0.01" min="0" id="dpFinalDelivery" class="form-control form-control-sm" value="{{ $dpFinalDelivery }}" placeholder="Leave blank for Not Configured">
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="border-left:4px solid #F59E0B !important;background:#FFFBEB;">
                            <h6 class="fw-bold mb-3">B. Customer Missed Collection Fine</h6>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Missed Collection Fine ({{ $currency }})</label>
                                <input type="number" step="0.01" min="0" id="custCollection" class="form-control form-control-sm" value="{{ $custCollection }}" placeholder="Leave blank for Not Configured">
                            </div>
                            <div class="small text-muted">Customers are never fined for missed Final Delivery under this policy.</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Arrival Grace / Waiting Period (Minutes)</label>
                        <input type="number" min="1" max="120" id="waitingMinutes" class="form-control form-control-sm" value="{{ $waitingMinutes }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Minimum Contact Attempts Required</label>
                        <input type="number" min="1" max="10" id="minContacts" class="form-control form-control-sm" value="{{ $minContacts }}" required>
                    </div>
                </div>

                <div id="dnSaveAlert" class="alert d-none small py-2 mb-3"></div>
                <button type="submit" id="dnSaveBtn" class="btn btn-dark px-4 fw-semibold" style="color:#FFC629;">Save Settings</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('deliveryNoShowFinesForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('dnSaveBtn');
    const alertBox = document.getElementById('dnSaveAlert');
    btn.disabled = true;
    alertBox.classList.add('d-none');
    try {
        const res = await fetch("{{ route('admin.settings.delivery-no-show-fines.update') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value },
            body: JSON.stringify({
                enabled: document.getElementById('dnEnabled').checked ? 1 : 0,
                dp_collection: document.getElementById('dpCollection').value,
                dp_final_delivery: document.getElementById('dpFinalDelivery').value,
                cust_collection: document.getElementById('custCollection').value,
                waiting_minutes: document.getElementById('waitingMinutes').value,
                min_contacts: document.getElementById('minContacts').value
            })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.message || 'Save failed.');
        alertBox.className = 'alert alert-success small py-2 mb-3';
        alertBox.textContent = d.message;
        alertBox.classList.remove('d-none');
    } catch (err) {
        alertBox.className = 'alert alert-danger small py-2 mb-3';
        alertBox.textContent = err.message;
        alertBox.classList.remove('d-none');
    } finally {
        btn.disabled = false;
    }
});
</script>
@endpush
