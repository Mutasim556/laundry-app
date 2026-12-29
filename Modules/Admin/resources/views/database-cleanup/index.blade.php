@extends('admin::layouts.app')

@section('title', 'Database Cleanup')

@section('content')
@php
    $liveBookingsCount = \Illuminate\Support\Facades\Schema::hasTable('bookings') ? \Illuminate\Support\Facades\DB::table('bookings')->count() : 0;
    $livePaymentsCount = \Illuminate\Support\Facades\Schema::hasTable('booking_customer_payments') ? \Illuminate\Support\Facades\DB::table('booking_customer_payments')->count() : 0;
    $isLocalEnv = (bool) ($envStatus['allowed'] ?? false);
@endphp

<div class="container-fluid py-3" style="max-width: 960px;">
    <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 mb-4">
        <!-- Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 border-bottom">
            <div class="d-flex align-items-center gap-3">
                <div class="d-inline-flex align-items-center justify-content-center rounded-3"
                     style="width: 44px; height: 44px; background-color: #FFF8E5; border: 1px solid #FDE68A; color: #B45309;">
                    <i class="ti ti-database fs-5"></i>
                </div>
                <div>
                    <h5 class="fw-bold mb-0 text-dark">Database Cleanup</h5>
                    <div class="small text-muted">Manage your development booking data</div>
                </div>
            </div>
            <span class="badge rounded-pill px-3 py-2 fw-semibold {{ $isLocalEnv ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                <i class="ti {{ $isLocalEnv ? 'ti-circle-check' : 'ti-lock' }} me-1"></i>
                {{ $isLocalEnv ? ucfirst($envStatus['environment'] ?? 'Local') . ' / Test' : 'Blocked (' . ($envStatus['environment'] ?? 'Unknown') . ')' }}
            </span>
        </div>

        <!-- Connected Database -->
        <div class="py-3">
            <div class="small text-muted">Connected Database</div>
            <div class="fw-bold text-dark fs-6">{{ $envStatus['database_name'] ?? 'unknown' }}</div>
        </div>

        <!-- 2x2 KPI Grid -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6">
                <div class="p-3 rounded-3 border bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted">Bookings</span>
                        <i class="ti ti-clipboard-list text-warning"></i>
                    </div>
                    <div class="fs-3 fw-bold text-dark">{{ $liveBookingsCount }}</div>
                    <div class="small text-muted">Live database count</div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="p-3 rounded-3 border bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted">Payment Records</span>
                        <i class="ti ti-credit-card text-secondary"></i>
                    </div>
                    <div class="fs-3 fw-bold text-dark">{{ $livePaymentsCount }}</div>
                    <div class="small text-muted">Live source count</div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="p-3 rounded-3 border bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted">Protected Records</span>
                        <i class="ti ti-shield-exclamation text-warning"></i>
                    </div>
                    <div class="fs-4 fw-bold text-dark">Review</div>
                    <div class="small text-muted">Financial safety checks</div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="p-3 rounded-3 border bg-white h-100">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted">Backup Requirement</span>
                        <i class="ti ti-database-export text-success"></i>
                    </div>
                    <div class="fs-4 fw-bold text-dark">{{ $isLocalEnv ? 'Optional' : 'Required' }}</div>
                    <div class="small text-muted">Approved disposable test DB only</div>
                </div>
            </div>
        </div>

        <!-- Choose Cleanup Mode -->
        <div class="mb-3">
            <div class="fw-bold text-dark mb-2">Choose Cleanup Mode</div>
            <label class="d-flex align-items-start gap-2 p-2 rounded-3 mb-2" style="cursor: pointer;">
                <input type="radio" name="cleanup_mode_choice" value="safe" class="form-check-input mt-1">
                <div>
                    <span class="fw-semibold text-dark"><i class="ti ti-shield-check text-success me-1"></i>Safe Booking Cleanup</span>
                    <span class="small text-muted ms-1">Remove only eligible test bookings. Preserve protected financial records.</span>
                </div>
            </label>
            <label class="d-flex align-items-start gap-2 p-2 rounded-3" style="cursor: pointer; background-color: #FFF8E5; border: 1px solid #FDE68A;">
                <input type="radio" name="cleanup_mode_choice" value="complete" class="form-check-input mt-1" checked>
                <div>
                    <span class="fw-semibold text-dark"><i class="ti ti-trash text-danger me-1"></i>Complete Test Booking Reset</span>
                    <span class="small text-muted ms-1">Remove disposable bookings and related test transaction history. Preserve master data.</span>
                </div>
            </label>
            <div class="mt-2 ps-4 small" id="qrTagResetOptions">
                <div class="fw-semibold text-dark mb-1">QR Tag Management Reset</div>
                <label class="form-check form-check-inline">
                    <input type="checkbox" id="chkClearQrHistory" class="form-check-input" checked>
                    <span class="form-check-label">Clear Test QR Tag History</span>
                </label>
                <label class="form-check form-check-inline">
                    <input type="checkbox" id="chkResetTagAllocations" class="form-check-input" checked>
                    <span class="form-check-label">Reset Test Tag Allocations</span>
                </label>
            </div>
        </div>

        <!-- Warning -->
        <div class="p-3 rounded-3 mb-3" style="background-color: #FFF8E5; border: 1px solid #FDE68A;">
            <div class="fw-semibold text-dark small mb-1">
                <i class="ti ti-alert-triangle text-warning-emphasis me-1"></i>Permanent test data deletion
            </div>
            <div class="small text-muted">No backup required for a verified disposable test database. Deleted data cannot be recovered without a backup.</div>
        </div>

        <!-- Primary Action -->
        <button type="button" id="btnPreviewSelectedMode"
                class="btn w-100 fw-bold py-2 text-white rounded-3"
                style="background-color: #171717;"
                data-safe-url="{{ route('admin.database-cleanup.preview') }}"
                data-complete-url="{{ route('admin.database-cleanup.complete-reset.preview') }}">
            <i class="ti ti-search me-1"></i><span id="btnPreviewLabel">Preview Complete Reset</span>
        </button>

        <div id="cleanupPreviewOutput" class="mt-3 d-none"></div>
    </div>
</div>

<!-- Complete Reset Confirmation Modal -->
<div class="modal fade" id="confirmCompleteResetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger-subtle">
                <h6 class="modal-title fw-bold text-danger">Confirm Complete Test Booking Reset</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <p class="text-danger fw-semibold">This permanently deletes the selected disposable test booking history and associated test financial records from the verified local/test database.</p>
                <div id="completeResetModalSummary" class="p-2 rounded bg-light border mb-3"></div>
                <label class="form-label fw-semibold">Type <code>RESET TEST BOOKINGS</code> to confirm:</label>
                <input type="text" id="completeResetPhraseInput" class="form-control form-control-sm" placeholder="RESET TEST BOOKINGS" autocomplete="off">
                <div id="completeResetModalError" class="alert alert-danger py-2 mt-2 d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="btnExecuteCompleteReset" class="btn btn-sm btn-danger fw-bold"
                        data-url="{{ route('admin.database-cleanup.complete-reset.execute') }}">
                    Execute Complete Reset
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    var radios = document.querySelectorAll('input[name="cleanup_mode_choice"]');
    var previewBtn = document.getElementById('btnPreviewSelectedMode');
    var previewLabel = document.getElementById('btnPreviewLabel');
    var output = document.getElementById('cleanupPreviewOutput');
    var executeBtn = document.getElementById('btnExecuteCompleteReset');
    var phraseInput = document.getElementById('completeResetPhraseInput');
    var modalErr = document.getElementById('completeResetModalError');
    var modalSummary = document.getElementById('completeResetModalSummary');
    var activePreviewId = null;

    function selectedMode() {
        var checked = document.querySelector('input[name="cleanup_mode_choice"]:checked');
        return checked ? checked.value : 'complete';
    }

    radios.forEach(function (r) {
        r.addEventListener('change', function () {
            previewLabel.textContent = selectedMode() === 'safe' ? 'Preview Safe Cleanup' : 'Preview Complete Reset';
            output.classList.add('d-none');
        });
    });

    if (previewBtn) {
        previewBtn.addEventListener('click', async function () {
            previewBtn.disabled = true;
            output.classList.remove('d-none');
            output.innerHTML = '<div class="small text-muted">Analyzing database records...</div>';
            try {
                if (selectedMode() === 'safe') {
                    var res = await fetch(previewBtn.dataset.safeUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ module: 'booking_service', mode: 'safe_test' })
                    });
                    var json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Safe preview failed.');
                    output.innerHTML = '<div class="alert alert-info small mb-0">Safe Cleanup Preview: <strong>' + (json.data.eligible_bookings_count ?? 0) + '</strong> eligible booking(s) found.</div>';
                    return;
                }

                var res = await fetch(previewBtn.dataset.completeUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        clear_qr_history: document.getElementById('chkClearQrHistory')?.checked ?? true,
                        reset_tag_allocations: document.getElementById('chkResetTagAllocations')?.checked ?? true
                    })
                });
                var json = await res.json();
                if (!res.ok || !json.data) throw new Error(json.message || 'Preview failed.');
                var d = json.data;
                activePreviewId = d.preview_id;

                if (!d.gate.allowed) {
                    output.innerHTML = '<div class="alert alert-danger small mb-0"><strong>Blocked:</strong> ' + d.gate.reason + '</div>';
                    return;
                }

                var rowsHtml = d.table_counts.filter(t => t.count > 0).map(t => '<li><code>' + t.table + '</code>: <strong>' + t.count + '</strong></li>').join('');
                output.innerHTML =
                    '<div class="alert alert-warning small"><strong>Ready:</strong> ' + d.total_bookings + ' booking(s), ' + d.total_rows + ' total rows, ' + d.pickup_photo_files + ' photo file(s).</div>' +
                    (rowsHtml ? '<details class="mb-3"><summary class="small fw-semibold text-dark" style="cursor:pointer;">Cleanup Details (' + d.table_counts.filter(t => t.count > 0).length + ' tables with data)</summary><ul class="small mt-2 mb-0">' + rowsHtml + '</ul></details>' : '') +
                    '<button type="button" class="btn btn-sm btn-danger fw-bold" data-bs-toggle="modal" data-bs-target="#confirmCompleteResetModal">Proceed to Complete Reset</button>';

                modalSummary.innerHTML = 'Database: <strong>' + d.gate.database_name + '</strong> | Env: <strong>' + d.gate.environment + '</strong> | Bookings: <strong>' + d.total_bookings + '</strong> | Rows: <strong>' + d.total_rows + '</strong>';
            } catch (e) {
                output.innerHTML = '<div class="alert alert-danger small mb-0">' + e.message + '</div>';
            } finally {
                previewBtn.disabled = false;
            }
        });
    }

    if (executeBtn) {
        executeBtn.addEventListener('click', async function () {
            executeBtn.disabled = true;
            modalErr.classList.add('d-none');
            try {
                var res = await fetch(executeBtn.dataset.url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({
                        preview_id: activePreviewId,
                        confirmation_phrase: phraseInput.value,
                        idempotency_key: 'cbr_' + Date.now()
                    })
                });
                var json = await res.json();
                if (!res.ok || !json.success) throw new Error(json.message || 'Reset failed.');
                window.location.reload();
            } catch (e) {
                modalErr.textContent = e.message;
                modalErr.classList.remove('d-none');
                executeBtn.disabled = false;
            }
        });
    }
});
</script>
@endsection
