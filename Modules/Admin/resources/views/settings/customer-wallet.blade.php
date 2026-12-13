@extends('admin::layouts.app')

@section('title', 'Customer Wallet & Initial Payment Settings')

@section('content')
<style>
    .fg-settings-card {
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        background: #FFFFFF;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
    .fg-stat-card {
        border-radius: 14px;
        padding: 1rem 1.15rem;
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        height: 100%;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }
    .fg-stat-card--green { border-left: 4px solid #16A34A; background: linear-gradient(180deg, #F0FDF4 0%, #FFFFFF 100%); }
    .fg-stat-card--slate { border-left: 4px solid #64748B; background: linear-gradient(180deg, #F8FAFC 0%, #FFFFFF 100%); }
    .fg-stat-card--amber { border-left: 4px solid #F59E0B; background: linear-gradient(180deg, #FFFBEB 0%, #FFFFFF 100%); }
    .fg-stat-card--blue  { border-left: 4px solid #3B82F6; background: linear-gradient(180deg, #EFF6FF 0%, #FFFFFF 100%); }
    .fg-icon-box {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .fg-btn-primary {
        background-color: #171717;
        border-color: #171717;
        color: #FFC629;
        font-weight: 600;
    }
    .fg-btn-primary:hover, .fg-btn-primary:focus {
        background-color: #262626;
        border-color: #262626;
        color: #FFC629;
    }
    .fg-btn-primary:disabled {
        opacity: 0.65;
    }
    .fg-preview-box {
        background: #FFF8E5;
        border: 1px solid #FDE68A;
        border-radius: 12px;
        padding: 1rem;
    }
</style>

<div class="container-fluid py-3">
    {{-- Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fg-icon-box" style="background:#FFF8E5;border:1px solid #FDE68A;color:#B45309;">
                <i data-feather="credit-card" style="width:18px;height:18px;"></i>
            </span>
            <div>
                <h4 class="fw-bold mb-0" style="color:#171717;">Customer Wallet &amp; Initial Payment</h4>
                <p class="text-muted mb-0 small">Control mandatory booking deposits and manage customer wallet balances.</p>
            </div>
        </div>
        <a href="{{ route('admin.customer-wallets.index') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold">
            <i data-feather="users" class="me-1" style="width:15px;height:15px;"></i> View Customer Wallets
        </a>
    </div>

    {{-- 3 Compact Status Overview Cards --}}
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div id="topStatusCard" class="fg-stat-card {{ $enabled ? 'fg-stat-card--green' : 'fg-stat-card--slate' }} d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Initial Payment Status</div>
                    <div class="fs-4 fw-bold mt-1" id="topStatusValue" style="color:{{ $enabled ? '#16A34A' : '#475569' }};">
                        {{ $enabled ? 'Enabled' : 'Disabled' }}
                    </div>
                </div>
                <span class="fg-icon-box" style="background:{{ $enabled ? '#DCFCE7' : '#E2E8F0' }};color:{{ $enabled ? '#16A34A' : '#475569' }};">
                    <i data-feather="shield" style="width:18px;height:18px;"></i>
                </span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="fg-stat-card fg-stat-card--amber d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Required Initial Payment</div>
                    <div class="fs-4 fw-bold mt-1" id="topAmountValue" style="color:#171717;">
                        {{ $currency }} {{ $amountFormatted }}
                    </div>
                </div>
                <span class="fg-icon-box" style="background:#FEF3C7;color:#B45309;">
                    <i data-feather="dollar-sign" style="width:18px;height:18px;"></i>
                </span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="fg-stat-card fg-stat-card--blue d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Payment Requirement</div>
                    <div class="fs-6 fw-bold mt-1" style="color:#1D4ED8;">Verified Online Payment</div>
                </div>
                <span class="fg-icon-box" style="background:#DBEAFE;color:#1D4ED8;">
                    <i data-feather="check-circle" style="width:18px;height:18px;"></i>
                </span>
            </div>
        </div>
    </div>

    {{-- Main Content --}}
    <div class="row g-3">
        {{-- Left: Initial Payment Configuration --}}
        <div class="col-lg-7">
            <div class="fg-settings-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-start mb-3 gap-2">
                    <div>
                        <h5 class="fw-bold mb-1" style="color:#171717;">Initial Payment Configuration</h5>
                        <p class="text-muted small mb-0">Require customers to pay a verified initial amount before confirming a booking.</p>
                    </div>
                    <span id="unsavedBadge" class="badge bg-warning text-dark d-none">Unsaved Changes</span>
                </div>

                <form id="initialPaymentSettingsForm" novalidate>
                    @csrf
                    <div class="d-flex justify-content-between align-items-center p-3 rounded-3 bg-light border mb-3 gap-3">
                        <div>
                            <label for="initialPaymentEnabled" class="fw-semibold mb-0 d-block" style="color:#171717;cursor:pointer;">
                                Mandatory Initial Payment
                            </label>
                            <div class="small text-muted">Customers must pay via Stripe or PayPal before booking confirmation.</div>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span id="toggleStateLabel" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                                {{ $enabled ? 'Enabled' : 'Disabled' }}
                            </span>
                            <div class="form-check form-switch fs-4 mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="initialPaymentEnabled" name="enabled" value="1" {{ $enabled ? 'checked' : '' }}>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="initialPaymentAmount" class="form-label fw-semibold" style="color:#171717;">
                            Required Initial Payment Amount
                        </label>
                        <div class="input-group">
                            <span class="input-group-text fw-bold bg-light">{{ $currency }}</span>
                            <input type="number" step="0.01" min="0" max="100000" class="form-control" id="initialPaymentAmount" name="amount" value="{{ $amountFormatted }}" required>
                        </div>
                        <div id="amountValidationError" class="invalid-feedback d-block d-none"></div>
                        <div class="form-text">Saved amount is retained if you temporarily disable Mandatory Initial Payment.</div>
                    </div>

                    <div id="saveAlertBox" class="alert d-none small py-2 mb-3" role="alert"></div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="submit" class="btn fg-btn-primary px-4" id="saveInitialPaymentBtn">
                            <span id="saveBtnSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
                            <i data-feather="save" class="me-1" style="width:15px;height:15px;"></i> Save Settings
                        </button>
                        <button type="button" class="btn btn-outline-secondary d-none" id="resetChangesBtn">
                            <i data-feather="refresh-cw" class="me-1" style="width:14px;height:14px;"></i> Reset Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Right: Live Checkout Preview + Current Saved Configuration --}}
        <div class="col-lg-5 d-flex flex-column gap-3">
            <div class="fg-settings-card p-4">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i data-feather="eye" style="width:16px;height:16px;color:#B45309;"></i>
                    <h6 class="fw-bold mb-0" style="color:#171717;">How It Works at Checkout</h6>
                </div>
                <div class="fg-preview-box mb-2">
                    <div class="d-flex justify-content-between py-1 small">
                        <span class="text-muted">Example Booking Total</span>
                        <span class="fw-semibold">{{ $currency }} 100.00</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small">
                        <span class="text-muted">Configured Initial Payment</span>
                        <span class="fw-semibold" id="previewConfigured">{{ $currency }} {{ $amountFormatted }}</span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between py-1">
                        <span class="fw-semibold text-dark">Customer Pays Initially</span>
                        <span class="fw-bold text-success" id="previewPaysNow">{{ $currency }} {{ $enabled ? $amountFormatted : '0.00' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-1 small">
                        <span class="text-muted">Remaining Balance</span>
                        <span class="fw-bold text-dark" id="previewRemaining">{{ $currency }} {{ $enabled ? number_format(max(0, 100 - (float) $amountFormatted), 2) : '100.00' }}</span>
                    </div>
                </div>
                <div class="small text-muted">Initial payment cannot exceed the booking's final payable amount.</div>
            </div>

            <div class="fg-settings-card p-4">
                <h6 class="fw-bold mb-3" style="color:#171717;">Current Saved Configuration</h6>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Current Saved Status</span>
                    <span id="savedStatusBadge" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                        {{ $enabled ? 'Enabled' : 'Disabled' }}
                    </span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Current Saved Required Amount</span>
                    <span class="fw-semibold" id="savedAmountDisplay">{{ $currency }} {{ $amountFormatted }}</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Last Updated</span>
                    <span id="savedUpdatedAt">{{ $updatedAt ?: 'Never' }}</span>
                </div>
                <div class="d-flex justify-content-between py-2 small">
                    <span class="text-muted">Updated By</span>
                    <span id="savedUpdatedBy">{{ $updatedBy ?: '—' }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const currency = @json($currency);
    let savedState = {
        enabled: @json($enabled),
        amount: @json($amountFormatted),
    };
    let isSaving = false;

    const elForm = document.getElementById('initialPaymentSettingsForm');
    const elToggle = document.getElementById('initialPaymentEnabled');
    const elToggleLabel = document.getElementById('toggleStateLabel');
    const elAmount = document.getElementById('initialPaymentAmount');
    const elAmountErr = document.getElementById('amountValidationError');
    const elUnsavedBadge = document.getElementById('unsavedBadge');
    const elSaveBtn = document.getElementById('saveInitialPaymentBtn');
    const elSaveSpinner = document.getElementById('saveBtnSpinner');
    const elResetBtn = document.getElementById('resetChangesBtn');
    const elAlertBox = document.getElementById('saveAlertBox');

    function updatePreviewAndUnsaved() {
        const isEnabled = elToggle.checked;
        const rawVal = parseFloat(elAmount.value);
        const validAmount = !isNaN(rawVal) && rawVal >= 0 ? rawVal : 0;
        const capped = isEnabled ? Math.min(100, validAmount) : 0;
        const remaining = Math.max(0, 100 - capped);

        elToggleLabel.className = 'badge ' + (isEnabled ? 'bg-success' : 'bg-secondary');
        elToggleLabel.textContent = isEnabled ? 'Enabled' : 'Disabled';

        document.getElementById('previewConfigured').textContent = `${currency} ${validAmount.toFixed(2)}`;
        document.getElementById('previewPaysNow').textContent = `${currency} ${capped.toFixed(2)}`;
        document.getElementById('previewRemaining').textContent = `${currency} ${remaining.toFixed(2)}`;

        const dirty = (isEnabled !== savedState.enabled) || (validAmount.toFixed(2) !== parseFloat(savedState.amount).toFixed(2));
        elUnsavedBadge.classList.toggle('d-none', !dirty);
        elResetBtn.classList.toggle('d-none', !dirty);
    }

    elToggle.addEventListener('change', updatePreviewAndUnsaved);
    elAmount.addEventListener('input', function () {
        elAmountErr.classList.add('d-none');
        elAmount.classList.remove('is-invalid');
        updatePreviewAndUnsaved();
    });

    elResetBtn.addEventListener('click', function () {
        elToggle.checked = savedState.enabled;
        elAmount.value = savedState.amount;
        elAmountErr.classList.add('d-none');
        elAmount.classList.remove('is-invalid');
        elAlertBox.classList.add('d-none');
        updatePreviewAndUnsaved();
    });

    elForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (isSaving) return;

        const val = parseFloat(elAmount.value);
        if (isNaN(val) || val < 0 || val > 100000) {
            elAmount.classList.add('is-invalid');
            elAmountErr.textContent = 'Please enter a valid non-negative amount.';
            elAmountErr.classList.remove('d-none');
            return;
        }

        isSaving = true;
        elSaveBtn.disabled = true;
        elSaveSpinner.classList.remove('d-none');
        elAlertBox.classList.add('d-none');

        try {
            const res = await fetch("{{ route('admin.settings.customer-wallet.update') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                },
                body: JSON.stringify({
                    enabled: elToggle.checked ? 1 : 0,
                    amount: val.toFixed(2)
                })
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Validation failed.');
            }

            savedState = {
                enabled: Boolean(data.enabled),
                amount: data.amount_formatted,
            };
            elAmount.value = data.amount_formatted;

            // Update Saved Configuration & Top Status Cards
            document.getElementById('topStatusValue').textContent = data.enabled ? 'Enabled' : 'Disabled';
            document.getElementById('topStatusValue').style.color = data.enabled ? '#16A34A' : '#475569';
            document.getElementById('topStatusCard').className = 'fg-stat-card ' + (data.enabled ? 'fg-stat-card--green' : 'fg-stat-card--slate') + ' d-flex justify-content-between align-items-center';
            document.getElementById('topAmountValue').textContent = `${data.currency} ${data.amount_formatted}`;

            const savedBadge = document.getElementById('savedStatusBadge');
            savedBadge.className = 'badge ' + (data.enabled ? 'bg-success' : 'bg-secondary');
            savedBadge.textContent = data.enabled ? 'Enabled' : 'Disabled';
            document.getElementById('savedAmountDisplay').textContent = `${data.currency} ${data.amount_formatted}`;
            document.getElementById('savedUpdatedAt').textContent = data.updated_at;
            document.getElementById('savedUpdatedBy').textContent = data.updated_by;

            elAlertBox.className = 'alert alert-success small py-2 mb-3';
            elAlertBox.textContent = data.message;
            elAlertBox.classList.remove('d-none');
            updatePreviewAndUnsaved();
        } catch (err) {
            elAlertBox.className = 'alert alert-danger small py-2 mb-3';
            elAlertBox.textContent = err.message || 'Network error while saving settings. Your unsaved changes are preserved.';
            elAlertBox.classList.remove('d-none');
        } finally {
            isSaving = false;
            elSaveBtn.disabled = false;
            elSaveSpinner.classList.add('d-none');
        }
    });
})();
</script>
@endpush
