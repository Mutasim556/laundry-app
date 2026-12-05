@extends('admin::layouts.app')

@section('title', 'Booking Management')

@push('styles')
<style>
    .ab-header-card {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 55%, #FEF3C7 100%);
        border: 1px solid #FDE68A;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(255, 198, 41, 0.14);
    }
    .ab-kpi-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 0.9rem 1rem;
        position: relative;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        cursor: pointer;
    }
    .ab-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06);
    }
    .ab-kpi-bar {
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 4px;
    }
    .ab-kpi-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .ab-ajax-wrap.is-loading {
        opacity: 0.55;
        pointer-events: none;
        transition: opacity 0.18s ease;
    }
    .admin-bookings-page {
        width: 100%;
        min-width: 0;
        max-width: 100%;
    }
    .admin-bookings-page .ab-bookings-card {
        min-width: 0;
        max-width: 100%;
    }
    .admin-bookings-page .ab-table-scroll {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        overscroll-behavior-x: contain;
        -webkit-overflow-scrolling: touch;
    }
    .admin-bookings-page .ab-table-scroll table {
        width: max-content;
        min-width: 100%;
    }
    .admin-bookings-page .ab-table-scroll th,
    .admin-bookings-page .ab-table-scroll td {
        white-space: nowrap;
    }
    @media (prefers-reduced-motion: reduce) {
        .ab-kpi-card, .ab-ajax-wrap.is-loading { transition: none !important; }
        .ab-kpi-card:hover { transform: none !important; }
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-3 admin-bookings-page">
    <!-- Compact Modern Header (Website Manager Style) -->
    <div class="ab-header-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <span class="ab-kpi-icon" style="width: 44px; height: 44px; background: #FFC629; color: #171717;">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                </span>
                <div>
                    <h4 class="mb-0 fw-bold" style="color: #171717;">Booking Management</h4>
                    <div class="small text-muted">Manage customer bookings, assignments, and delivery progress.</div>
                </div>
            </div>

            <!-- Month-Wise Navigation -->
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2" id="abMonthHeading" style="background: #171717; color: #FFC629; font-size: 0.8rem;">
                    {{ $period['month_label'] }}
                </span>
                <div class="input-group input-group-sm" style="width: auto;">
                    <button type="button" id="abPrevBtn" class="btn btn-outline-dark bg-white" data-month="{{ $period['prev_month'] }}" data-year="{{ $period['prev_year'] }}" title="Previous Month">&lsaquo;</button>
                    <select id="abMonthSelect" class="form-select" style="max-width: 120px;">
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected($period['month'] === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
                        @endfor
                    </select>
                    <select id="abYearSelect" class="form-select" style="max-width: 85px;">
                        @for($y = $period['current_year'] - 3; $y <= $period['current_year'] + 1; $y++)
                            <option value="{{ $y }}" @selected($period['year'] === $y)>{{ $y }}</option>
                        @endfor
                    </select>
                    <button type="button" id="abNextBtn" class="btn btn-outline-dark bg-white" data-month="{{ $period['next_month'] }}" data-year="{{ $period['next_year'] }}" title="Next Month">&rsaquo;</button>
                </div>
                <button type="button" id="abCurrentBtn" class="btn btn-sm btn-outline-dark bg-white">Current Month</button>
                <button type="button" id="abRefreshBtn" class="btn btn-sm btn-dark">Refresh</button>
            </div>
        </div>
    </div>

    <!-- Current Action Required (Live Across All Months) -->
    <div class="card border-0 shadow-sm rounded-4 mb-3" style="background: #FFFDF7; border: 1px solid #FDE68A !important;">
        <div class="card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <span class="fw-bold text-dark">Current Action Required (All Months):</span>
                <span class="badge bg-white text-dark border">Awaiting Store: <strong id="abPaStore">{{ $pendingActions['awaiting_store'] }}</strong></span>
                <span class="badge bg-white text-dark border">Awaiting Collection DP: <strong id="abPaCol">{{ $pendingActions['awaiting_collection_dp'] }}</strong></span>
                <span class="badge bg-white text-dark border">Store Processing: <strong id="abPaProc">{{ $pendingActions['store_processing'] }}</strong></span>
                <span class="badge bg-white text-dark border">Awaiting Final DP: <strong id="abPaFinal">{{ $pendingActions['awaiting_final_dp'] }}</strong></span>
            </div>
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" id="abActiveOnly">
                <label class="form-check-label small fw-semibold" for="abActiveOnly">All Active Bookings (All Months)</label>
            </div>
        </div>
    </div>

    <!-- 6 Monthly Cohort KPI Cards -->
    <div class="row g-2 g-md-3 mb-3">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="">
                <div class="ab-kpi-bar" style="background: #171717;"></div>
                <div class="small text-muted">Created (Cohort)</div>
                <div class="fs-4 fw-bold mt-1" id="abStatTotal">{{ $stats['total'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="processing">
                <div class="ab-kpi-bar" style="background: #3B82F6;"></div>
                <div class="small text-muted">Processing</div>
                <div class="fs-4 fw-bold mt-1 text-primary" id="abStatProc">{{ $stats['processing'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="store_processing">
                <div class="ab-kpi-bar" style="background: #8B5CF6;"></div>
                <div class="small text-muted">Store Stage</div>
                <div class="fs-4 fw-bold mt-1" style="color: #6D28D9;" id="abStatStore">{{ $stats['store_stage'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="on_delivery">
                <div class="ab-kpi-bar" style="background: #F59E0B;"></div>
                <div class="small text-muted">On Delivery</div>
                <div class="fs-4 fw-bold mt-1 text-warning-emphasis" id="abStatDel">{{ $stats['on_delivery'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="completed">
                <div class="ab-kpi-bar" style="background: #16A34A;"></div>
                <div class="small text-muted">Completed</div>
                <div class="fs-4 fw-bold mt-1 text-success" id="abStatComp">{{ $stats['completed'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ab-kpi-card js-ab-kpi-filter" data-status="cancelled">
                <div class="ab-kpi-bar" style="background: #EF4444;"></div>
                <div class="small text-muted">Cancelled</div>
                <div class="fs-4 fw-bold mt-1 text-danger" id="abStatCanc">{{ $stats['cancelled'] }}</div>
            </div>
        </div>
    </div>

    <!-- Compact Monthly Charts -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <h6 class="fw-bold mb-2 small text-uppercase text-muted">Daily New Bookings</h6>
                <div id="abDailyChart" style="min-height: 180px;"></div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <h6 class="fw-bold mb-2 small text-uppercase text-muted">Status Distribution</h6>
                <div id="abStatusChart" style="min-height: 180px;"></div>
            </div>
        </div>
    </div>

    <!-- Modern AJAX Filter Toolbar -->
    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body p-3">
            <form id="abFilterForm" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Search</label>
                    <input type="text" id="abSearch" class="form-control form-control-sm" placeholder="Ref, customer, phone, email...">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Booking Status</label>
                    <select id="abStatus" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach($statusLabels as $val => $lbl)
                            <option value="{{ $val }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Payment</label>
                    <select id="abPayment" class="form-select form-select-sm">
                        <option value="">All Payments</option>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="refunded">Refunded</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Store</label>
                    <select id="abStore" class="form-select form-select-sm">
                        <option value="">All Stores</option>
                        @foreach($stores as $st)
                            <option value="{{ $st->id }}">{{ $st->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Sort By</label>
                    <select id="abSort" class="form-select form-select-sm">
                        <option value="newest">Newest First</option>
                        <option value="oldest">Oldest First</option>
                        <option value="amount_desc">Highest Amount</option>
                        <option value="amount_asc">Lowest Amount</option>
                    </select>
                </div>
                <div class="col-12 col-md-1 d-flex">
                    <button type="button" id="abResetBtn" class="btn btn-sm btn-outline-secondary w-100">Reset</button>
                </div>
            </form>
        </div>
    </div>

    <div id="abErrorAlert" class="alert alert-danger d-none py-2 small" role="alert"></div>

    <!-- Responsive Booking Table -->
    <div class="card border-0 shadow-sm rounded-4 ab-bookings-card">
        <div class="card-body p-3 ab-ajax-wrap" id="abResultsWrap">
            @include('admin::bookings.partials.table')
        </div>
    </div>
</div>

<!-- Booking Quick View Modal -->
<div class="modal fade" id="abQuickViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header" style="background: #FFF8E5;">
                <h6 class="modal-title fw-bold">Booking Quick View <span id="abQvRef" class="text-primary"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small" id="abQvBody">Loading...</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-dark" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Admin Cancel Booking Modal -->
<div class="modal fade" id="abCancelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header" style="background: #FEF2F2;">
                <h6 class="modal-title fw-bold text-danger">Cancel Booking <span id="abCancelRef"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="abCancelForm" method="POST" action="#">
                @csrf
                <div class="modal-body small">
                    <div id="abCancelError" class="alert alert-danger py-2 d-none"></div>
                    <div class="mb-3">
                        <label for="abCancelReason" class="form-label fw-semibold">Cancellation Reason <span class="text-danger">*</span></label>
                        <textarea id="abCancelReason" name="cancellation_reason" rows="2" class="form-control form-control-sm" required placeholder="Explain why this booking is being cancelled..."></textarea>
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="abApplyCharge" name="apply_charge" value="1">
                        <label class="form-check-label fw-semibold" for="abApplyCharge">Apply Manual Cancellation Charge?</label>
                    </div>
                    <div id="abChargeFields" class="p-2 rounded-3 bg-light border d-none">
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label for="abChargeAmount" class="form-label fw-semibold mb-1">Amount (<span id="abChargeCurrency">GBP</span>)</label>
                                <input type="number" step="0.01" min="0" id="abChargeAmount" name="charge_amount" class="form-control form-control-sm" value="0.00">
                            </div>
                            <div class="col-6">
                                <label for="abChargeReason" class="form-label fw-semibold mb-1">Charge Reason</label>
                                <input type="text" id="abChargeReason" name="charge_reason" class="form-control form-control-sm" placeholder="Manual cancellation charge">
                            </div>
                        </div>
                        <div>
                            <label for="abAdminNotes" class="form-label fw-semibold mb-1">Admin Notes</label>
                            <input type="text" id="abAdminNotes" name="admin_notes" class="form-control form-control-sm" placeholder="Internal notes...">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Keep Booking</button>
                    <button type="submit" id="abCancelSubmitBtn" class="btn btn-sm btn-danger fw-semibold">Confirm Cancellation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('admin/dist/libs/apexcharts/dist/apexcharts.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const baseUrl = @json(route('admin.bookings.index'));
    const initialCharts = @json($charts);
    let ctrl = null, seq = 0, timer = null;
    let dailyChart = null, statusChart = null;

    function renderCharts(chartsData) {
        if (typeof ApexCharts === 'undefined' || !chartsData) return;
        if (dailyChart) { try { dailyChart.destroy(); } catch (e) {} }
        if (statusChart) { try { statusChart.destroy(); } catch (e) {} }

        const dEl = document.getElementById('abDailyChart');
        if (dEl && chartsData.daily) {
            dailyChart = new ApexCharts(dEl, {
                chart: { type: 'bar', height: 180, toolbar: { show: false } },
                colors: ['#FFC629'],
                series: [{ name: 'Bookings', data: chartsData.daily.series || [] }],
                xaxis: { categories: chartsData.daily.labels || [] },
                dataLabels: { enabled: false },
            });
            dailyChart.render();
        }

        const sEl = document.getElementById('abStatusChart');
        if (sEl && chartsData.status_distribution) {
            statusChart = new ApexCharts(sEl, {
                chart: { type: 'donut', height: 180 },
                labels: chartsData.status_distribution.labels || [],
                series: chartsData.status_distribution.series || [],
                legend: { position: 'bottom' },
            });
            statusChart.render();
        }
    }

    function buildParams(page) {
        const p = new URLSearchParams();
        p.set('month', document.getElementById('abMonthSelect').value);
        p.set('year', document.getElementById('abYearSelect').value);
        p.set('active_only', document.getElementById('abActiveOnly').checked ? '1' : '0');
        const q = (document.getElementById('abSearch').value || '').trim();
        if (q) p.set('q', q);
        const st = document.getElementById('abStatus').value;
        if (st) p.set('booking_status', st);
        const pay = document.getElementById('abPayment').value;
        if (pay) p.set('payment_status', pay);
        const storeId = document.getElementById('abStore').value;
        if (storeId) p.set('store_id', storeId);
        p.set('sort', document.getElementById('abSort').value);
        if (page > 1) p.set('page', String(page));
        return p;
    }

    async function load(page) {
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        const mySeq = ++seq;
        const params = buildParams(page || 1);
        const url = baseUrl + '?' + params.toString();

        const wrap = document.getElementById('abResultsWrap');
        const err = document.getElementById('abErrorAlert');
        wrap.classList.add('is-loading');
        err.classList.add('d-none');

        try {
            const res = await fetch(url, {
                signal: ctrl.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            const data = await res.json();
            if (mySeq !== seq) return;
            if (!res.ok || data.status !== 'ok') throw new Error(data.message || 'Failed to load bookings.');

            document.getElementById('abMonthHeading').textContent = data.month_label;
            document.getElementById('abPrevBtn').dataset.month = data.prev_month;
            document.getElementById('abPrevBtn').dataset.year = data.prev_year;
            document.getElementById('abNextBtn').dataset.month = data.next_month;
            document.getElementById('abNextBtn').dataset.year = data.next_year;

            if (data.stats) {
                document.getElementById('abStatTotal').textContent = data.stats.total;
                document.getElementById('abStatProc').textContent = data.stats.processing;
                document.getElementById('abStatStore').textContent = data.stats.store_stage;
                document.getElementById('abStatDel').textContent = data.stats.on_delivery;
                document.getElementById('abStatComp').textContent = data.stats.completed;
                document.getElementById('abStatCanc').textContent = data.stats.cancelled;
            }
            if (data.pending_actions) {
                document.getElementById('abPaStore').textContent = data.pending_actions.awaiting_store;
                document.getElementById('abPaCol').textContent = data.pending_actions.awaiting_collection_dp;
                document.getElementById('abPaProc').textContent = data.pending_actions.store_processing;
                document.getElementById('abPaFinal').textContent = data.pending_actions.awaiting_final_dp;
            }

            wrap.innerHTML = data.results_html;
            renderCharts(data.charts);
            window.history?.replaceState({}, '', url);
        } catch (e) {
            if (e.name === 'AbortError' || mySeq !== seq) return;
            err.textContent = e.message || 'Unable to load bookings.';
            err.classList.remove('d-none');
        } finally {
            if (mySeq === seq) wrap.classList.remove('is-loading');
        }
    }

    ['abMonthSelect', 'abYearSelect', 'abActiveOnly', 'abStatus', 'abPayment', 'abStore', 'abSort'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => load(1));
    });
    document.getElementById('abSearch')?.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => load(1), 300);
    });
    document.getElementById('abPrevBtn')?.addEventListener('click', function () {
        document.getElementById('abMonthSelect').value = this.dataset.month;
        document.getElementById('abYearSelect').value = this.dataset.year;
        load(1);
    });
    document.getElementById('abNextBtn')?.addEventListener('click', function () {
        document.getElementById('abMonthSelect').value = this.dataset.month;
        document.getElementById('abYearSelect').value = this.dataset.year;
        load(1);
    });
    document.getElementById('abCurrentBtn')?.addEventListener('click', () => {
        document.getElementById('abMonthSelect').value = '{{ $period['current_month'] }}';
        document.getElementById('abYearSelect').value = '{{ $period['current_year'] }}';
        load(1);
    });
    document.getElementById('abRefreshBtn')?.addEventListener('click', () => load(1));
    document.getElementById('abResetBtn')?.addEventListener('click', () => {
        document.getElementById('abSearch').value = '';
        document.getElementById('abStatus').value = '';
        document.getElementById('abPayment').value = '';
        document.getElementById('abStore').value = '';
        document.getElementById('abSort').value = 'newest';
        document.getElementById('abActiveOnly').checked = false;
        document.getElementById('abMonthSelect').value = '{{ $period['current_month'] }}';
        document.getElementById('abYearSelect').value = '{{ $period['current_year'] }}';
        load(1);
    });

    document.querySelectorAll('.js-ab-kpi-filter').forEach(card => {
        card.addEventListener('click', () => {
            document.getElementById('abStatus').value = card.dataset.status || '';
            load(1);
        });
    });

    document.addEventListener('click', e => {
        const pagLink = e.target.closest('.ab-pagination a');
        if (pagLink) {
            e.preventDefault();
            const p = parseInt(new URL(pagLink.href, window.location.origin).searchParams.get('page') || '1', 10);
            load(isNaN(p) ? 1 : p);
            return;
        }

        const qvBtn = e.target.closest('.js-ab-quick-view');
        if (qvBtn) {
            const url = qvBtn.dataset.url;
            document.getElementById('abQvRef').textContent = '';
            document.getElementById('abQvBody').innerHTML = 'Loading...';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('abQuickViewModal')).show();
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(d => {
                    document.getElementById('abQvRef').textContent = d.reference || '';
                    document.getElementById('abQvBody').innerHTML = d.html || '';
                })
                .catch(() => {
                    document.getElementById('abQvBody').innerHTML = '<div class="text-danger">Unable to load booking details.</div>';
                });
            return;
        }

        const cancelBtn = e.target.closest('.js-ab-cancel-btn');
        if (cancelBtn) {
            document.getElementById('abCancelForm').action = cancelBtn.dataset.url;
            document.getElementById('abCancelRef').textContent = cancelBtn.dataset.ref || '';
            document.getElementById('abChargeCurrency').textContent = cancelBtn.dataset.currency || 'GBP';
            document.getElementById('abCancelError').classList.add('d-none');
            document.getElementById('abCancelForm').reset();
            document.getElementById('abChargeFields').classList.add('d-none');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('abCancelModal')).show();
        }
    });

    document.getElementById('abApplyCharge')?.addEventListener('change', function () {
        document.getElementById('abChargeFields').classList.toggle('d-none', !this.checked);
    });

    let abCancelling = false;
    document.getElementById('abCancelForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (abCancelling) return;
        abCancelling = true;
        const btn = document.getElementById('abCancelSubmitBtn');
        const err = document.getElementById('abCancelError');
        btn.disabled = true;
        btn.textContent = 'Cancelling...';
        err.classList.add('d-none');

        try {
            const res = await fetch(this.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new FormData(this),
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Unable to cancel booking.');
            }
            bootstrap.Modal.getInstance(document.getElementById('abCancelModal'))?.hide();
            load(1);
        } catch (ex) {
            err.textContent = ex.message || 'Cancellation failed.';
            err.classList.remove('d-none');
        } finally {
            abCancelling = false;
            btn.disabled = false;
            btn.textContent = 'Confirm Cancellation';
        }
    });

    renderCharts(initialCharts);
});
</script>
@endpush
