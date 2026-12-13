@extends('admin::layouts.app')

@section('title', 'Booking OTP Settings')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1" style="color:#171717;">Booking OTP Settings</h4>
            <p class="text-muted mb-0 small">Control OTP verification for Delivery Person booking finalization.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">Finalization Verification</h5>
                        <span id="otpUnsavedBadge" class="badge bg-warning text-dark d-none">Unsaved Changes</span>
                    </div>

                    <form id="bookingOtpForm">
                        @csrf
                        <div class="d-flex justify-content-between align-items-center p-3 rounded-3 bg-light border mb-3 gap-3">
                            <div>
                                <label for="bookingOtpToggle" class="fw-semibold mb-1 d-block" style="cursor:pointer;">
                                    Require OTP for Booking Finalization
                                </label>
                                <div id="otpModeDesc" class="small text-muted">
                                    {{ $enabled
                                        ? 'Delivery Persons must verify the required OTP before finalizing an eligible booking.'
                                        : 'Eligible Delivery Persons can finalize a booking without OTP verification.' }}
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span id="otpToggleBadge" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $enabled ? 'Enabled' : 'Disabled' }}
                                </span>
                                <div class="form-check form-switch fs-4 mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="bookingOtpToggle" name="enabled" value="1" {{ $enabled ? 'checked' : '' }}>
                                </div>
                            </div>
                        </div>

                        <div id="otpDisableWarning" class="alert alert-warning small {{ $enabled ? 'd-none' : '' }}">
                            Disabling OTP removes the Customer OTP confirmation requirement for this step. Booking assignment, status, QR Tag and payment safeguards will remain active.
                        </div>

                        <div id="otpSaveAlert" class="alert d-none small py-2 mb-3" role="alert"></div>

                        <button type="submit" id="saveOtpBtn" class="btn btn-dark px-4 fw-semibold" style="color:#FFC629;">
                            <span id="otpSaveSpinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
                            Save Settings
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3">Current Saved Status</h6>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">OTP Requirement</span>
                        <span id="savedOtpBadge" class="badge {{ $enabled ? 'bg-success' : 'bg-secondary' }}">
                            {{ $enabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Last Updated</span>
                        <span id="savedOtpAt">{{ $updatedAt ?: 'Never' }}</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 small">
                        <span class="text-muted">Updated By</span>
                        <span id="savedOtpBy">{{ $updatedBy ?: '—' }}</span>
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
    let savedEnabled = @json($enabled);
    const elToggle = document.getElementById('bookingOtpToggle');
    const elBadge = document.getElementById('otpToggleBadge');
    const elDesc = document.getElementById('otpModeDesc');
    const elWarn = document.getElementById('otpDisableWarning');
    const elUnsaved = document.getElementById('otpUnsavedBadge');
    const elAlert = document.getElementById('otpSaveAlert');
    const elBtn = document.getElementById('saveOtpBtn');
    const elSpin = document.getElementById('otpSaveSpinner');

    elToggle.addEventListener('change', function () {
        const on = elToggle.checked;
        elBadge.className = 'badge ' + (on ? 'bg-success' : 'bg-secondary');
        elBadge.textContent = on ? 'Enabled' : 'Disabled';
        elDesc.textContent = on
            ? 'Delivery Persons must verify the required OTP before finalizing an eligible booking.'
            : 'Eligible Delivery Persons can finalize a booking without OTP verification.';
        elWarn.classList.toggle('d-none', on);
        elUnsaved.classList.toggle('d-none', on === savedEnabled);
    });

    document.getElementById('bookingOtpForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        elBtn.disabled = true;
        elSpin.classList.remove('d-none');
        elAlert.classList.add('d-none');

        try {
            const res = await fetch("{{ route('admin.settings.booking-otp.update') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value
                },
                body: JSON.stringify({ enabled: elToggle.checked ? 1 : 0 })
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Save failed.');

            savedEnabled = Boolean(data.enabled);
            elUnsaved.classList.add('d-none');
            const sb = document.getElementById('savedOtpBadge');
            sb.className = 'badge ' + (savedEnabled ? 'bg-success' : 'bg-secondary');
            sb.textContent = savedEnabled ? 'Enabled' : 'Disabled';
            document.getElementById('savedOtpAt').textContent = data.updated_at;
            document.getElementById('savedOtpBy').textContent = data.updated_by;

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
