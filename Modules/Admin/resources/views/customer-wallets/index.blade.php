@extends('admin::layouts.app')

@section('title', 'Customer Wallets & Booking Initial Payments')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1">Customer Wallets</h4>
            <p class="text-muted mb-0 small">Track customer wallet balances, booking-reserved funds, and release eligible cancelled deposits.</p>
        </div>
        <a href="{{ route('admin.settings.customer-wallet') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold">
            <i data-feather="sliders" class="me-1" style="width:14px;height:14px;"></i> Initial Payment Settings
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #3B82F6 !important;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Total Wallet Funds</div>
                    <div class="fs-4 fw-bold mt-1" id="kpiTotalFunds">{{ $currency }} {{ number_format(($totals->total_sum ?? 0) / 100, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #F59E0B !important;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Reserved for Bookings</div>
                    <div class="fs-4 fw-bold text-warning mt-1" id="kpiReservedFunds">{{ $currency }} {{ number_format(($totals->reserved_sum ?? 0) / 100, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #16A34A !important;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Available Balance</div>
                    <div class="fs-4 fw-bold text-success mt-1" id="kpiAvailableFunds">{{ $currency }} {{ number_format(($totals->available_sum ?? 0) / 100, 2) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #EF4444 !important;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Cancelled w/ Reserved</div>
                    <div class="fs-4 fw-bold text-danger mt-1" id="kpiCancelledReserved">{{ $currency }} {{ number_format(($cancelledReservedSum ?? 0) / 100, 2) }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Customer Wallets List --}}
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h5 class="fw-bold mb-3">Customer Wallet Balances</h5>
            <form method="GET" class="row g-2 mb-3">
                <div class="col-md-5">
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search customer name, email, or phone...">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-dark btn-sm">Search</button>
                    @if($search !== '')
                        <a href="{{ route('admin.customer-wallets.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                    @endif
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Customer</th>
                            <th class="text-end">Available</th>
                            <th class="text-end">Reserved</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($wallets as $wallet)
                            <tr data-wallet-row-id="{{ $wallet->id }}">
                                <td>
                                    <div class="fw-semibold">{{ $wallet->user?->name ?? 'Customer #' . $wallet->user_id }}</div>
                                    <div class="small text-muted">{{ $wallet->user?->email }}</div>
                                </td>
                                <td class="text-end text-success fw-semibold wallet-row-avail">{{ $wallet->currency }} {{ number_format($wallet->available_minor / 100, 2) }}</td>
                                <td class="text-end text-warning fw-semibold wallet-row-res">{{ $wallet->currency }} {{ number_format($wallet->reserved_minor / 100, 2) }}</td>
                                <td class="text-end fw-bold wallet-row-total">{{ $wallet->currency }} {{ number_format($wallet->total_minor / 100, 2) }}</td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-warning fw-semibold text-dark open-wallet-view-btn" data-wallet-id="{{ $wallet->id }}" style="background:#FFC629;border-color:#FFC629;">
                                            View
                                        </button>
                                        <a href="{{ route('admin.customer-wallets.show', $wallet) }}" class="btn btn-sm btn-outline-dark">Ledger</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No customer wallets found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">{{ $wallets->links() }}</div>
        </div>
    </div>
</div>

{{-- Customer Wallet Details Modal --}}
<div class="modal fade" id="customerWalletDetailsModal" tabindex="-1" aria-labelledby="customerWalletDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="customerWalletDetailsModalLabel">Customer Wallet Details</h5>
                    <div class="small text-muted" id="cwModalCustomerMeta">Review booking deposits, reserved funds and wallet release eligibility.</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <a href="#" id="cwModalLedgerLink" class="btn btn-sm btn-outline-dark">View Ledger</a>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body">
                {{-- Wallet Summary Cards --}}
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card border-0 bg-light h-100" style="border-left:4px solid #16A34A !important;">
                            <div class="card-body py-3">
                                <div class="small text-muted fw-semibold text-uppercase">Available Balance</div>
                                <div class="fs-4 fw-bold text-success mt-1" id="cwModalAvail">—</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-light h-100" style="border-left:4px solid #F59E0B !important;">
                            <div class="card-body py-3">
                                <div class="small text-muted fw-semibold text-uppercase">Reserved for Bookings</div>
                                <div class="fs-4 fw-bold text-warning mt-1" id="cwModalRes">—</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 bg-light h-100" style="border-left:4px solid #3B82F6 !important;">
                            <div class="card-body py-3">
                                <div class="small text-muted fw-semibold text-uppercase">Total Wallet Funds</div>
                                <div class="fs-4 fw-bold text-primary mt-1" id="cwModalTotal">—</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="cwModalAlert" class="alert d-none small py-2 mb-3" role="alert"></div>

                {{-- Inline Release Confirmation Panel (no nested modal) --}}
                <div id="cwInlineReleasePanel" class="card border-warning mb-4 d-none" style="background:#FFF8E5;">
                    <div class="card-body">
                        <h6 class="fw-bold mb-2">Confirm Release to Available Balance</h6>
                        <div class="row g-2 small mb-3" id="cwInlineReleaseSummary"></div>
                        <div class="mb-2">
                            <label for="cwInlineReason" class="form-label small fw-semibold mb-1">Admin Reason</label>
                            <input type="text" id="cwInlineReason" class="form-control form-control-sm" placeholder="e.g., Cancelled booking deposit release">
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" id="cwInlineConfirmBtn" class="btn btn-warning btn-sm fw-bold text-dark" style="background:#FFC629;border-color:#FFC629;">Confirm Release</button>
                            <button type="button" id="cwInlineCancelBtn" class="btn btn-outline-secondary btn-sm">Cancel</button>
                        </div>
                    </div>
                </div>

                {{-- Bookings & Initial Payments --}}
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <h6 class="fw-bold mb-0">Bookings &amp; Initial Payments</h6>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Booking filter">
                        <button type="button" class="btn btn-dark cw-filter-btn active" data-filter="cancelled_reserved">Cancelled &amp; Reserved</button>
                        <button type="button" class="btn btn-outline-dark cw-filter-btn" data-filter="cancelled">Cancelled</button>
                        <button type="button" class="btn btn-outline-dark cw-filter-btn" data-filter="all">All Bookings</button>
                    </div>
                </div>

                <div class="table-responsive d-none d-md-block">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Booking Ref</th>
                                <th>Booking Status</th>
                                <th class="text-end">Initial Payment</th>
                                <th class="text-end">Reserved</th>
                                <th class="text-end">Eligible Release</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="cwModalBookingsBody"></tbody>
                    </table>
                </div>

                <div id="cwModalMobileBookings" class="d-md-none d-flex flex-column gap-2"></div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Release Reserved Wallet Funds Modal --}}
<div class="modal fade" id="releaseFundsModal" tabindex="-1" aria-labelledby="releaseFundsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="releaseFundsModalLabel">Release Reserved Wallet Funds</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="releaseModalContent">
                    <div class="text-center py-3"><div class="spinner-border spinner-border-sm"></div></div>
                </div>
                <div class="mt-3">
                    <label for="releaseReasonInput" class="form-label small fw-semibold">Admin Reason / Confirmation Note</label>
                    <textarea id="releaseReasonInput" class="form-control form-control-sm" rows="2" placeholder="e.g., Customer cancelled before store assignment"></textarea>
                    <div id="releaseErrorBox" class="alert alert-danger small mt-2 d-none mb-0"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="confirmReleaseBtn" class="btn btn-warning btn-sm fw-bold text-dark" style="background-color:#FFC629;border-color:#FFC629;">
                    Confirm Release to Available
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const listUrl = "{{ route('admin.customer-wallets.booking-initial-payments') }}";
    const baseReleaseUrl = "{{ url('/admin/customer-wallets/bookings') }}";
    let currentPage = 1;
    let activeReleaseBookingId = null;
    let debounceTimer = null;

    const elBody = document.getElementById('bipTableBody');
    const elSearch = document.getElementById('bipSearch');
    const elStatus = document.getElementById('bipBookingStatus');
    const elResStatus = document.getElementById('bipReservationStatus');
    const elMethod = document.getElementById('bipPaymentMethod');
    const elReset = document.getElementById('bipResetBtn');
    const elRefresh = document.getElementById('refreshBookingsBtn');
    const elPagBar = document.getElementById('bipPagBar');
    const elPrev = document.getElementById('bipPrevBtn');
    const elNext = document.getElementById('bipNextBtn');
    const elPageInd = document.getElementById('bipPageIndicator');

    async function loadBookings(page = 1) {
        currentPage = page;
        const params = new URLSearchParams({
            page: String(page),
            search: elSearch ? elSearch.value.trim() : '',
            booking_status: elStatus ? elStatus.value : '',
            reservation_status: elResStatus ? elResStatus.value : '',
            payment_method: elMethod ? elMethod.value : '',
        });

        try {
            const res = await fetch(`${listUrl}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!data.success) return;

            document.getElementById('kpiTotalFunds').textContent = `${data.totals.currency} ${data.totals.total_formatted}`;
            document.getElementById('kpiReservedFunds').textContent = `${data.totals.currency} ${data.totals.reserved_formatted}`;
            document.getElementById('kpiAvailableFunds').textContent = `${data.totals.currency} ${data.totals.available_formatted}`;
            document.getElementById('kpiCancelledReserved').textContent = `${data.totals.currency} ${data.totals.cancelled_reserved_formatted}`;

            if (elBody) renderRows(data.bookings, data.pagination);
        } catch (e) {
            if (elBody) elBody.innerHTML = '<tr><td colspan="9" class="text-center text-danger py-4">Failed to load booking initial payments.</td></tr>';
        }
    }

    function renderRows(rows, pag) {
        if (!rows.length) {
            elBody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">No matching booking initial payments found.</td></tr>';
            elPagBar.classList.add('d-none');
            return;
        }

        elBody.innerHTML = rows.map(r => {
            const resBadge = r.eligible_for_release
                ? '<span class="badge bg-danger">Eligible for Release</span>'
                : (r.reservation_status === 'Released'
                    ? '<span class="badge bg-success">Released</span>'
                    : '<span class="badge bg-warning text-dark">' + r.reservation_status + '</span>');

            const releaseBtn = r.eligible_for_release
                ? `<button type="button" class="btn btn-sm btn-warning fw-semibold text-dark open-release-btn" data-id="${r.id}" style="background:#FFC629;border-color:#FFC629;">Release to Available</button>`
                : '';

            const ledgerBtn = r.ledger_url
                ? `<a href="${r.ledger_url}" class="btn btn-sm btn-outline-secondary">Ledger</a>`
                : '';

            return `
                <tr>
                    <td class="fw-semibold">${r.reference}</td>
                    <td>
                        <div class="fw-semibold small">${r.customer_name}</div>
                        <div class="small text-muted">${r.customer_email}</div>
                    </td>
                    <td><span class="badge bg-light text-dark border">${r.booking_status}</span></td>
                    <td class="text-end">${r.currency} ${r.initial_payment_formatted}</td>
                    <td class="text-end fw-semibold">${r.currency} ${r.reserved_formatted}</td>
                    <td class="text-end fw-bold ${r.eligible_for_release ? 'text-danger' : 'text-muted'}">${r.currency} ${r.eligible_release_formatted}</td>
                    <td>${resBadge}</td>
                    <td class="small">${r.payment_method}</td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-1 flex-wrap">
                            ${releaseBtn}
                            <a href="${r.booking_url}" class="btn btn-sm btn-outline-dark">View Booking</a>
                            ${ledgerBtn}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        if (pag.last_page > 1) {
            elPagBar.classList.remove('d-none');
            elPageInd.textContent = `Page ${pag.current_page} of ${pag.last_page}`;
            elPrev.disabled = pag.current_page <= 1;
            elNext.disabled = pag.current_page >= pag.last_page;
        } else {
            elPagBar.classList.add('d-none');
        }
    }

    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.open-release-btn');
        if (!btn) return;

        activeReleaseBookingId = btn.dataset.id;
        const modalEl = document.getElementById('releaseFundsModal');
        const content = document.getElementById('releaseModalContent');
        const errBox = document.getElementById('releaseErrorBox');
        document.getElementById('releaseReasonInput').value = '';
        errBox.classList.add('d-none');
        content.innerHTML = '<div class="text-center py-3"><div class="spinner-border spinner-border-sm"></div></div>';
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else if (window.jQuery) {
            window.jQuery(modalEl).modal('show');
        }

        try {
            const res = await fetch(`${baseReleaseUrl}/${activeReleaseBookingId}/release-preview`, { headers: { 'Accept': 'application/json' } });
            const d = await res.json();
            if (!res.ok || !d.success) throw new Error(d.message || 'Not eligible.');

            content.innerHTML = `
                <div class="list-group list-group-flush small">
                    <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Booking Reference</span><span class="fw-bold">${d.reference}</span></div>
                    <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Customer</span><span>${d.customer_name}</span></div>
                    <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Release Amount</span><span class="fw-bold text-success">${d.currency} ${d.release_formatted}</span></div>
                    <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Available Before → After</span><span>${d.currency} ${d.available_before_formatted} → <strong>${d.currency} ${d.available_after_formatted}</strong></span></div>
                    <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Reserved Before → After</span><span>${d.currency} ${d.reserved_before_formatted} → <strong>${d.currency} ${d.reserved_after_formatted}</strong></span></div>
                </div>
            `;
        } catch (err) {
            content.innerHTML = `<div class="alert alert-danger small mb-0">${err.message}</div>`;
        }
    });

    document.getElementById('confirmReleaseBtn').addEventListener('click', async function () {
        if (!activeReleaseBookingId) return;
        const btn = this;
        const reason = document.getElementById('releaseReasonInput').value.trim();
        const errBox = document.getElementById('releaseErrorBox');
        if (reason.length < 3) {
            errBox.textContent = 'Please enter a brief reason (at least 3 characters).';
            errBox.classList.remove('d-none');
            return;
        }

        btn.disabled = true;
        errBox.classList.add('d-none');

        try {
            const res = await fetch(`${baseReleaseUrl}/${activeReleaseBookingId}/release`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({ reason })
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Release failed.');

            const modalEl = document.getElementById('releaseFundsModal');
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getInstance(modalEl)?.hide();
            } else if (window.jQuery) {
                window.jQuery(modalEl).modal('hide');
            }
            loadBookings(currentPage);
        } catch (err) {
            errBox.textContent = err.message || 'Release failed.';
            errBox.classList.remove('d-none');
        } finally {
            btn.disabled = false;
        }
    });

    if (elSearch) elSearch.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadBookings(1), 300);
    });
    if (elStatus) elStatus.addEventListener('change', () => loadBookings(1));
    if (elResStatus) elResStatus.addEventListener('change', () => loadBookings(1));
    if (elMethod) elMethod.addEventListener('change', () => loadBookings(1));
    if (elRefresh) elRefresh.addEventListener('click', () => loadBookings(currentPage));
    if (elReset) elReset.addEventListener('click', () => {
        elSearch.value = '';
        elStatus.value = '';
        elResStatus.value = '';
        elMethod.value = '';
        loadBookings(1);
    });
    if (elPrev) elPrev.addEventListener('click', () => { if (currentPage > 1) loadBookings(currentPage - 1); });
    if (elNext) elNext.addEventListener('click', () => loadBookings(currentPage + 1));

    // Customer Wallet Details Modal
    const cwBaseUrl = "{{ url('/admin/customer-wallets') }}";
    let cwActiveWalletId = null;
    let cwActiveFilter = 'cancelled_reserved';
    let cwActiveReleaseBookingId = null;
    let cwCachedBookings = [];

    async function loadCustomerWalletDetails(walletId, filter = 'cancelled_reserved') {
        cwActiveWalletId = walletId;
        cwActiveFilter = filter;
        const body = document.getElementById('cwModalBookingsBody');
        const mobileBody = document.getElementById('cwModalMobileBookings');
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Loading...</td></tr>';
        mobileBody.innerHTML = '';

        try {
            const res = await fetch(`${cwBaseUrl}/${walletId}/details?filter=${encodeURIComponent(filter)}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error('Failed to load wallet details.');

            document.getElementById('cwModalCustomerMeta').textContent = `${data.customer.name} (${data.customer.email}) • ${data.wallet.currency}`;
            document.getElementById('cwModalLedgerLink').href = data.wallet.ledger_url;
            document.getElementById('cwModalAvail').textContent = `${data.wallet.currency} ${data.wallet.available_formatted}`;
            document.getElementById('cwModalRes').textContent = `${data.wallet.currency} ${data.wallet.reserved_formatted}`;
            document.getElementById('cwModalTotal').textContent = `${data.wallet.currency} ${data.wallet.total_formatted}`;

            // Sync main table row
            const row = document.querySelector(`tr[data-wallet-row-id="${walletId}"]`);
            if (row) {
                row.querySelector('.wallet-row-avail').textContent = `${data.wallet.currency} ${data.wallet.available_formatted}`;
                row.querySelector('.wallet-row-res').textContent = `${data.wallet.currency} ${data.wallet.reserved_formatted}`;
                row.querySelector('.wallet-row-total').textContent = `${data.wallet.currency} ${data.wallet.total_formatted}`;
            }

            cwCachedBookings = data.bookings;
            renderCwBookings(data.bookings);
        } catch (err) {
            body.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-3">Unable to load wallet details.</td></tr>';
        }
    }

    function renderCwBookings(bookings) {
        const body = document.getElementById('cwModalBookingsBody');
        const mobileBody = document.getElementById('cwModalMobileBookings');
        if (!bookings.length) {
            body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No bookings found for this filter.</td></tr>';
            mobileBody.innerHTML = '<div class="text-center text-muted small py-3">No bookings found for this filter.</div>';
            return;
        }

        body.innerHTML = bookings.map(b => {
            const relBtn = b.eligible_for_release
                ? `<button type="button" class="btn btn-sm btn-warning fw-semibold text-dark cw-inline-release-btn" data-booking-id="${b.id}" style="background:#FFC629;border-color:#FFC629;">Release to Available</button>`
                : '';
            return `
                <tr>
                    <td class="fw-semibold">${b.reference}</td>
                    <td><span class="badge bg-light text-dark border">${b.booking_status}</span></td>
                    <td class="text-end">${b.currency} ${b.initial_payment_formatted}</td>
                    <td class="text-end fw-semibold">${b.currency} ${b.reserved_formatted}</td>
                    <td class="text-end fw-bold ${b.eligible_for_release ? 'text-danger' : 'text-muted'}">${b.currency} ${b.eligible_release_formatted}</td>
                    <td><span class="badge ${b.eligible_for_release ? 'bg-danger' : 'bg-secondary'}">${b.reservation_status}</span></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            ${relBtn}
                            <a href="${b.booking_url}" class="btn btn-sm btn-outline-dark">View Booking</a>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        mobileBody.innerHTML = bookings.map(b => {
            const relBtn = b.eligible_for_release
                ? `<button type="button" class="btn btn-sm btn-warning fw-semibold text-dark cw-inline-release-btn" data-booking-id="${b.id}" style="background:#FFC629;border-color:#FFC629;">Release to Available</button>`
                : '';
            return `
                <div class="card border">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold">${b.reference}</span>
                            <span class="badge ${b.eligible_for_release ? 'bg-danger' : 'bg-secondary'}">${b.reservation_status}</span>
                        </div>
                        <div class="small text-muted mb-2">Status: ${b.booking_status} • Reserved: ${b.currency} ${b.reserved_formatted}</div>
                        <div class="d-flex gap-2 flex-wrap">
                            ${relBtn}
                            <a href="${b.booking_url}" class="btn btn-sm btn-outline-dark">View Booking</a>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    document.addEventListener('click', function (e) {
        const viewBtn = e.target.closest('.open-wallet-view-btn');
        if (viewBtn) {
            const modalEl = document.getElementById('customerWalletDetailsModal');
            document.getElementById('cwInlineReleasePanel').classList.add('d-none');
            document.getElementById('cwModalAlert').classList.add('d-none');
            document.querySelectorAll('.cw-filter-btn').forEach(b => {
                const isDef = b.dataset.filter === 'cancelled_reserved';
                b.classList.toggle('btn-dark', isDef);
                b.classList.toggle('btn-outline-dark', !isDef);
                b.classList.toggle('active', isDef);
            });
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else if (window.jQuery) {
                window.jQuery(modalEl).modal('show');
            }
            loadCustomerWalletDetails(viewBtn.dataset.walletId, 'cancelled_reserved');
            return;
        }

        const filterBtn = e.target.closest('.cw-filter-btn');
        if (filterBtn && cwActiveWalletId) {
            document.querySelectorAll('.cw-filter-btn').forEach(b => {
                const active = b === filterBtn;
                b.classList.toggle('btn-dark', active);
                b.classList.toggle('btn-outline-dark', !active);
                b.classList.toggle('active', active);
            });
            loadCustomerWalletDetails(cwActiveWalletId, filterBtn.dataset.filter);
            return;
        }

        const relBtn = e.target.closest('.cw-inline-release-btn');
        if (relBtn) {
            const b = cwCachedBookings.find(x => String(x.id) === String(relBtn.dataset.bookingId));
            if (!b) return;
            cwActiveReleaseBookingId = b.id;
            document.getElementById('cwInlineReason').value = '';
            document.getElementById('cwInlineReleaseSummary').innerHTML = `
                <div class="col-6"><strong>Booking:</strong> ${b.reference}</div>
                <div class="col-6"><strong>Release:</strong> <span class="text-success fw-bold">${b.currency} ${b.eligible_release_formatted}</span></div>
                <div class="col-6"><strong>Available:</strong> ${b.currency} ${b.available_before_formatted} → <strong>${b.currency} ${b.available_after_formatted}</strong></div>
                <div class="col-6"><strong>Reserved:</strong> ${b.currency} ${b.reserved_before_formatted} → <strong>${b.currency} ${b.reserved_after_formatted}</strong></div>
            `;
            document.getElementById('cwInlineReleasePanel').classList.remove('d-none');
        }
    });

    document.getElementById('cwInlineCancelBtn').addEventListener('click', () => {
        document.getElementById('cwInlineReleasePanel').classList.add('d-none');
        cwActiveReleaseBookingId = null;
    });

    document.getElementById('cwInlineConfirmBtn').addEventListener('click', async function () {
        if (!cwActiveReleaseBookingId) return;
        const reason = document.getElementById('cwInlineReason').value.trim();
        const alertBox = document.getElementById('cwModalAlert');
        if (reason.length < 3) {
            alertBox.className = 'alert alert-danger small py-2 mb-3';
            alertBox.textContent = 'Please enter an Admin reason (at least 3 characters).';
            alertBox.classList.remove('d-none');
            return;
        }

        this.disabled = true;
        try {
            const res = await fetch(`${baseReleaseUrl}/${cwActiveReleaseBookingId}/release`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({ reason })
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.message || 'Release failed.');

            document.getElementById('cwInlineReleasePanel').classList.add('d-none');
            alertBox.className = 'alert alert-success small py-2 mb-3';
            alertBox.textContent = data.message;
            alertBox.classList.remove('d-none');

            await loadCustomerWalletDetails(cwActiveWalletId, cwActiveFilter);
            await loadBookings(currentPage);
        } catch (err) {
            alertBox.className = 'alert alert-danger small py-2 mb-3';
            alertBox.textContent = err.message || 'Release failed.';
            alertBox.classList.remove('d-none');
        } finally {
            this.disabled = false;
        }
    });

    loadBookings(1);
})();
</script>
@endpush
