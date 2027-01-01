@extends('admin::layouts.app')

@section('title', 'Customer Cancellation Fines')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1" style="color:#171717;">Customer Cancellation Fines</h4>
            <p class="text-muted mb-0 small">Configure fixed charges when a Customer requests to cancel a booking.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <form id="cancellationFinesForm">
                        @csrf
                        <div class="d-flex justify-content-between align-items-center p-3 rounded-3 bg-light border mb-4 gap-3">
                            <div>
                                <label for="finesEnabledToggle" class="fw-semibold mb-1 d-block" style="cursor:pointer;">
                                    Enable Customer Cancellation Fines
                                </label>
                                <div class="small text-muted">Applies only when a Customer manually requests cancellation. Admin-initiated cancellations are never fined automatically.</div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span id="finesStatusBadge" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $enabled ? 'Enabled' : 'Disabled' }}
                                </span>
                                <div class="form-check form-switch fs-4 mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="finesEnabledToggle" name="enabled" value="1" {{ $enabled ? 'checked' : '' }}>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border h-100" style="border-left:4px solid #F59E0B !important;background:#FFFBEB;">
                                    <h6 class="fw-bold mb-1">Stage 1 — After Store Assigned</h6>
                                    <p class="small text-muted mb-3">Applies after Store assignment until the first Collection Delivery Person assignment. If set to £0.00, no fine applies.</p>
                                    <label for="stage1Amount" class="form-label small fw-semibold">Fixed Fine Amount ({{ $currency }})</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text fw-bold">{{ $currency }}</span>
                                        <input type="number" step="0.01" min="0" max="100000" id="stage1Amount" class="form-control" value="{{ $stage1Formatted }}" placeholder="Leave blank for Not Configured">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 border h-100" style="border-left:4px solid #EF4444 !important;background:#FEF2F2;">
                                    <h6 class="fw-bold mb-1">Stage 2 — After Collection Delivery Person Assigned</h6>
                                    <p class="small text-muted mb-3">Applies once a Collection Delivery Person has ever been assigned. Replaces Stage 1, even when set to £0.00.</p>
                                    <label for="stage2Amount" class="form-label small fw-semibold">Fixed Fine Amount ({{ $currency }})</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text fw-bold">{{ $currency }}</span>
                                        <input type="number" step="0.01" min="0" max="100000" id="stage2Amount" class="form-control" value="{{ $stage2Formatted }}" placeholder="Leave blank for Not Configured">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="finesSaveAlert" class="alert d-none small py-2 mb-3" role="alert"></div>

                        <button type="submit" id="saveFinesBtn" class="btn btn-dark px-4 fw-semibold" style="color:#FFC629;">
                            <span id="finesSaveSpinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
                            Save Settings
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3">Current Saved Configuration</h6>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Policy Status</span>
                        <span id="savedFinesBadge" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                            {{ $enabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Stage 1 (Store Assigned)</span>
                        <span id="savedStage1" class="fw-semibold">{{ $stage1Formatted !== '' ? $currency . ' ' . $stage1Formatted : 'Not Configured' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Stage 2 (Collection Assigned)</span>
                        <span id="savedStage2" class="fw-semibold">{{ $stage2Formatted !== '' ? $currency . ' ' . $stage2Formatted : 'Not Configured' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Last Updated</span>
                        <span id="savedFinesAt">{{ $updatedAt ?: 'Never' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 small">
                        <span class="text-muted">Updated By</span>
                        <span id="savedFinesBy">{{ $updatedBy ?: '—' }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const elToggle = document.getElementById('finesEnabledToggle');
    const elBadge = document.getElementById('finesStatusBadge');
    const elAlert = document.getElementById('finesSaveAlert');
    const elBtn = document.getElementById('saveFinesBtn');
    const elSpin = document.getElementById('finesSaveSpinner');

    elToggle.addEventListener('change', () => {
        elBadge.className = 'badge ' + (elToggle.checked ? 'bg-success' : 'bg-secondary');
        elBadge.textContent = elToggle.checked ? 'Enabled' : 'Disabled';
    });

    document.getElementById('cancellationFinesForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        elBtn.disabled = true;
        elSpin.classList.remove('d-none');
        elAlert.classList.add('d-none');

        try {
            const res = await fetch("{{ route('admin.settings.customer-cancellation-fines.update') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                },
                body: JSON.stringify({
                    enabled: elToggle.checked ? 1 : 0,
                    stage1_amount: document.getElementById('stage1Amount').value,
                    stage2_amount: document.getElementById('stage2Amount').value
                })
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Save failed.');

            const sb = document.getElementById('savedFinesBadge');
            sb.className = 'badge ' + (data.enabled ? 'bg-success' : 'bg-secondary');
            sb.textContent = data.enabled ? 'Enabled' : 'Disabled';
            document.getElementById('savedStage1').textContent = data.stage1_formatted === 'Not Configured' ? 'Not Configured' : `${data.currency} ${data.stage1_formatted}`;
            document.getElementById('savedStage2').textContent = data.stage2_formatted === 'Not Configured' ? 'Not Configured' : `${data.currency} ${data.stage2_formatted}`;
            document.getElementById('savedFinesAt').textContent = data.updated_at;
            document.getElementById('savedFinesBy').textContent = data.updated_by;

            elAlert.className = 'alert alert-success small py-2 mb-3';
            elAlert.textContent = data.message;
            elAlert.classList.remove('d-none');
        } catch (err) {
            elAlert.className = 'alert alert-danger small py-2 mb-3';
            elAlert.textContent = err.message || 'Unable to save settings.';
            elAlert.classList.remove('d-none');
        } finally {
            elBtn.disabled = false;
            elSpin.classList.add('d-none');
        }
    });
})();
</script>
@endpush
