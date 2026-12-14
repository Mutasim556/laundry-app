<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>My Wallet | FreshGo Laundry</title>
    <link rel="icon" href="{{ class_exists(\Modules\Admin\Models\Setting::class) ? \Modules\Admin\Models\Setting::getFaviconUrl() : asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('admin/dist/libs/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/laundry-home.css') }}">
    <link rel="stylesheet" href="{{ asset('css/booking-address.css') }}">
    <style>
        body { font-family: 'Poppins', sans-serif; overflow-x: hidden; }
        .wallet-shell { max-width: 1140px; margin: 0 auto; }

        .wallet-hero-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #171717 0%, #262626 65%, #332a10 100%);
            color: #FFFFFF;
            border-radius: 18px;
            padding: 1.5rem;
            box-shadow: 0 12px 30px rgba(23, 23, 23, 0.16);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .wallet-hero-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 16px 36px rgba(23, 23, 23, 0.22);
        }
        .wallet-hero-orb-1 {
            position: absolute;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255, 198, 41, 0.25) 0%, rgba(255, 198, 41, 0) 70%);
            top: -60px;
            right: -40px;
            pointer-events: none;
        }
        .wallet-hero-orb-2 {
            position: absolute;
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255, 198, 41, 0.14) 0%, rgba(255, 198, 41, 0) 70%);
            bottom: -40px;
            left: 20%;
            pointer-events: none;
        }
        .wallet-hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(255, 198, 41, 0.16);
            color: #FFC629;
            border: 1px solid rgba(255, 198, 41, 0.35);
            border-radius: 999px;
            padding: 0.25rem 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .wallet-hero-amount {
            font-size: clamp(1.85rem, 3.2vw, 2.5rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
            line-height: 1.15;
        }

        .wallet-sec-card {
            border-radius: 16px;
            padding: 1.25rem;
            border: 1px solid #E2E8F0;
            background: #FFFFFF;
            height: 100%;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .wallet-sec-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.07);
        }
        .wallet-sec-card--reserved { border-left: 4px solid #F59E0B; background: linear-gradient(180deg, #FFFDF7 0%, #FFFFFF 100%); }
        .wallet-sec-card--total { border-left: 4px solid #3B82F6; background: linear-gradient(180deg, #F8FAFF 0%, #FFFFFF 100%); }
        .wallet-sec-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }
        .wallet-sec-icon--amber { background: #FEF3C7; color: #B45309; }
        .wallet-sec-icon--blue { background: #DBEAFE; color: #1D4ED8; }

        .wallet-overview-strip {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 0.85rem 1.1rem;
        }
        .wallet-overview-item {
            display: flex;
            flex-direction: column;
        }
        .wallet-overview-label { font-size: 0.72rem; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; }
        .wallet-overview-val { font-size: 0.95rem; color: #171717; font-weight: 700; }

        .wallet-history-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        }

        .tx-mobile-card {
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 0.9rem;
            background: #FFFFFF;
        }

        .skeleton-line {
            height: 16px;
            border-radius: 6px;
            background: linear-gradient(90deg, #F1F5F9 25%, #E2E8F0 50%, #F1F5F9 75%);
            background-size: 200% 100%;
            animation: walletShimmer 1.2s infinite;
        }
        @keyframes walletShimmer {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        @media (max-width: 767.98px) {
            .wallet-cards-row {
                display: flex !important;
                flex-wrap: nowrap !important;
                overflow-x: auto;
                scroll-snap-type: x mandatory;
                -webkit-overflow-scrolling: touch;
                gap: 0.75rem;
                padding-bottom: 0.5rem;
                scrollbar-width: none;
            }
            .wallet-cards-row::-webkit-scrollbar { display: none; }
            .wallet-cards-row > [class*="col-"] {
                flex: 0 0 100% !important;
                max-width: 100% !important;
                scroll-snap-align: start;
                padding-left: 0;
                padding-right: 0;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .wallet-hero-card, .wallet-sec-card, .skeleton-line {
                transition: none !important;
                animation: none !important;
            }
        }
    </style>
</head>
<body class="booking-page-body">
    @include('shared.header')

    <main class="py-4 py-md-5">
        <div class="container wallet-shell">
            {{-- Header --}}
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width:36px;height:36px;background:#FFF8E5;border:1px solid #FDE68A;font-size:1.1rem;">💳</span>
                        <h2 class="fw-bold mb-0" style="color: #171717;">My Wallet</h2>
                    </div>
                    <p class="text-muted mb-0 small">Manage your balance, booking deposits and wallet transactions.</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" id="refreshBalanceBtn" class="btn btn-dark btn-sm rounded-pill px-3 fw-semibold">
                        <span id="refreshBtnSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
                        ↻ Refresh Balance
                    </button>
                    <a href="{{ route('orders.index') }}" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold text-dark" style="background-color: #FFC629; border-color: #FFC629;">
                        📦 My Orders
                    </a>
                </div>
            </div>

            {{-- Error Alert (preserves existing balances) --}}
            <div id="walletErrorAlert" class="alert alert-danger d-none align-items-center justify-content-between mb-3" role="alert">
                <span id="walletErrorText">Unable to refresh wallet data. Showing last verified balances.</span>
                <button type="button" id="retryWalletBtn" class="btn btn-sm btn-outline-danger">Retry</button>
            </div>

            {{-- Main Hero + Secondary Balance Cards --}}
            <div class="row g-3 mb-3 wallet-cards-row">
                <div class="col-lg-5">
                    <div class="wallet-hero-card h-100 d-flex flex-column justify-content-between">
                        <div class="wallet-hero-orb-1"></div>
                        <div class="wallet-hero-orb-2"></div>
                        <div class="d-flex justify-content-between align-items-start mb-3 position-relative">
                            <span class="wallet-hero-badge">Available Balance</span>
                            <span style="font-size:1.4rem;" aria-hidden="true">👛</span>
                        </div>
                        <div class="position-relative">
                            <div class="wallet-hero-amount" id="availableBalanceDisplay" aria-live="polite">
                                {{ $currency }} {{ number_format($wallet->available_minor / 100, 2) }}
                            </div>
                            <div class="small mt-2" style="color: #CBD5E1;">Your currently available wallet balance.</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3-5 col-lg-3" style="flex: 1 0 0%;">
                    <div class="wallet-sec-card wallet-sec-card--reserved d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-uppercase" style="color:#B45309;">Reserved for Bookings</span>
                            <span class="wallet-sec-icon wallet-sec-icon--amber" aria-hidden="true">🔒</span>
                        </div>
                        <div>
                            <div class="fs-3 fw-bold text-dark" id="reservedBalanceDisplay">
                                {{ $currency }} {{ number_format($wallet->reserved_minor / 100, 2) }}
                            </div>
                            <div class="small text-muted mt-1">Committed to active bookings and cannot be spent again.</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3" style="flex: 1 0 0%;">
                    <div class="wallet-sec-card wallet-sec-card--total d-flex flex-column justify-content-between">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-uppercase" style="color:#1D4ED8;">Total Wallet Funds</span>
                            <span class="wallet-sec-icon wallet-sec-icon--blue" aria-hidden="true">🏦</span>
                        </div>
                        <div>
                            <div class="fs-3 fw-bold text-dark" id="totalBalanceDisplay">
                                {{ $currency }} {{ number_format($wallet->total_minor / 100, 2) }}
                            </div>
                            <div class="small text-muted mt-1">Available + Reserved funds held in your wallet.</div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Mobile Slider Controls --}}
            <div class="d-flex d-md-none justify-content-between align-items-center mb-3">
                <button type="button" id="walletCardPrev" class="btn btn-outline-dark btn-sm rounded-pill px-3" disabled>← Prev</button>
                <span id="walletCardCounter" class="small fw-semibold text-muted">1 / 3</span>
                <button type="button" id="walletCardNext" class="btn btn-outline-dark btn-sm rounded-pill px-3">Next →</button>
            </div>

            {{-- Quick Overview Strip --}}
            <div class="wallet-overview-strip mb-4">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="wallet-overview-item">
                            <span class="wallet-overview-label">Wallet Transactions</span>
                            <span class="wallet-overview-val" id="ovTotalTx">{{ $overview['total_transactions'] }}</span>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="wallet-overview-item">
                            <span class="wallet-overview-label">Active Reservations</span>
                            <span class="wallet-overview-val" id="ovActiveRes">{{ $overview['active_reservations'] }}</span>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="wallet-overview-item">
                            <span class="wallet-overview-label">Verified Initial Payments</span>
                            <span class="wallet-overview-val" id="ovInitPay">{{ $overview['verified_initial_payments'] }}</span>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="wallet-overview-item">
                            <span class="wallet-overview-label">Last Wallet Activity</span>
                            <span class="wallet-overview-val" id="ovLastActivity">{{ $overview['last_activity'] }}</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Transaction History --}}
            <div class="wallet-history-card p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <div>
                        <h5 class="fw-bold mb-0" style="color:#171717;">Transaction History</h5>
                        <p class="text-muted small mb-0">Track your wallet credits, reservations and booking payments.</p>
                    </div>
                    <span class="small text-muted" id="paginationSummary"></span>
                </div>

                {{-- Filters --}}
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-md-4">
                        <label for="txSearchInput" class="form-label small fw-semibold mb-1">Search</label>
                        <input type="text" id="txSearchInput" class="form-control form-control-sm" placeholder="Booking ref, transaction ref, or notes...">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="txTypeSelect" class="form-label small fw-semibold mb-1">Type</label>
                        <select id="txTypeSelect" class="form-select form-select-sm">
                            <option value="">All Types</option>
                            <option value="initial_payment_credit">Initial Payment</option>
                            <option value="booking_reservation">Booking Reservation</option>
                            <option value="booking_allocation">Booking Allocation</option>
                            <option value="reservation_release">Reservation Release</option>
                            <option value="refund_credit">Refund Credit</option>
                            <option value="admin_adjustment">Wallet Adjustment</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="txDateRangeSelect" class="form-label small fw-semibold mb-1">Date Range</label>
                        <select id="txDateRangeSelect" class="form-select form-select-sm">
                            <option value="all">All Time</option>
                            <option value="7d">Last 7 Days</option>
                            <option value="30d">Last 30 Days</option>
                            <option value="custom">Custom Range</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button type="button" id="clearFiltersBtn" class="btn btn-outline-secondary btn-sm">Clear Filters</button>
                    </div>
                </div>

                <div id="customDateInputs" class="row g-2 mb-3 d-none">
                    <div class="col-6 col-md-3">
                        <label for="txDateFrom" class="form-label small mb-1">From</label>
                        <input type="date" id="txDateFrom" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="txDateTo" class="form-label small mb-1">To</label>
                        <input type="date" id="txDateTo" class="form-control form-control-sm">
                    </div>
                </div>

                {{-- Loading Skeleton --}}
                <div id="txLoadingSkeleton" class="d-none py-3">
                    <div class="skeleton-line mb-2" style="width: 100%;"></div>
                    <div class="skeleton-line mb-2" style="width: 92%;"></div>
                    <div class="skeleton-line" style="width: 85%;"></div>
                </div>

                {{-- Desktop Table --}}
                <div id="txDesktopWrapper" class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Transaction</th>
                                <th>Date &amp; Time</th>
                                <th>Booking Ref</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="txTableBody"></tbody>
                    </table>
                </div>

                {{-- Mobile Cards --}}
                <div id="txMobileWrapper" class="d-md-none d-flex flex-column gap-2"></div>

                {{-- Empty / No Results States --}}
                <div id="txEmptyWalletState" class="text-center py-4 d-none">
                    <div class="fs-1 mb-2" aria-hidden="true">👛</div>
                    <h6 class="fw-bold mb-1">No Wallet Activity Yet</h6>
                    <p class="text-muted small mb-3">Your verified initial payments, booking reservations and wallet adjustments will appear here.</p>
                    <a href="{{ url('/services') }}" class="btn btn-warning btn-sm rounded-pill px-4 fw-bold text-dark" style="background-color: #FFC629; border-color: #FFC629;">Browse Services</a>
                </div>

                <div id="txNoResultsState" class="text-center py-4 d-none">
                    <div class="fs-2 mb-2" aria-hidden="true">🔍</div>
                    <h6 class="fw-bold mb-1">No matching transactions found.</h6>
                    <p class="text-muted small mb-0">Try adjusting your search or filter criteria.</p>
                </div>

                {{-- AJAX Pagination --}}
                <div id="txPaginationBar" class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top d-none">
                    <button type="button" id="prevPageBtn" class="btn btn-outline-secondary btn-sm">← Previous</button>
                    <span class="small text-muted" id="pageIndicator"></span>
                    <button type="button" id="nextPageBtn" class="btn btn-outline-secondary btn-sm">Next →</button>
                </div>
            </div>
        </div>
    </main>

    {{-- Transaction Details Modal --}}
    <div class="modal fade" id="txDetailsModal" tabindex="-1" aria-labelledby="txDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="modal-title fw-bold" id="txDetailsModalLabel">Transaction Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="txDetailsModalBody">
                    <div class="text-center py-4">
                        <div class="spinner-border spinner-border-sm text-warning" role="status"></div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    @include('shared.footer')
    @include('shared.bottom-nav')
    @include('shared.offcanvas-nav')

    <script src="{{ asset('admin/dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script>
    (function () {
        const dataUrl = "{{ route('customer.wallet.data') }}";
        const txDetailBaseUrl = "{{ url('/my-wallet/transactions') }}";
        let currentPage = 1;
        let isFetching = false;
        let debounceTimer = null;

        const elSearch = document.getElementById('txSearchInput');
        const elType = document.getElementById('txTypeSelect');
        const elDateRange = document.getElementById('txDateRangeSelect');
        const elCustomDates = document.getElementById('customDateInputs');
        const elDateFrom = document.getElementById('txDateFrom');
        const elDateTo = document.getElementById('txDateTo');
        const elClearBtn = document.getElementById('clearFiltersBtn');
        const elRefreshBtn = document.getElementById('refreshBalanceBtn');
        const elRefreshSpinner = document.getElementById('refreshBtnSpinner');
        const elErrorAlert = document.getElementById('walletErrorAlert');
        const elRetryBtn = document.getElementById('retryWalletBtn');

        const elSkeleton = document.getElementById('txLoadingSkeleton');
        const elDesktopWrap = document.getElementById('txDesktopWrapper');
        const elTableBody = document.getElementById('txTableBody');
        const elMobileWrap = document.getElementById('txMobileWrapper');
        const elEmptyWallet = document.getElementById('txEmptyWalletState');
        const elNoResults = document.getElementById('txNoResultsState');
        const elPagBar = document.getElementById('txPaginationBar');
        const elPagSummary = document.getElementById('paginationSummary');
        const elPageIndicator = document.getElementById('pageIndicator');
        const elPrevBtn = document.getElementById('prevPageBtn');
        const elNextBtn = document.getElementById('nextPageBtn');

        function hasActiveFilters() {
            return elSearch.value.trim() !== '' || elType.value !== '' || elDateRange.value !== 'all';
        }

        function amountHtml(tx) {
            const sign = tx.direction === 'credit' || tx.direction === 'release' ? '+' : (tx.direction === 'debit' ? '−' : '');
            const cls = tx.direction === 'credit' || tx.direction === 'release'
                ? 'text-success'
                : (tx.direction === 'debit' ? 'text-danger' : 'text-warning-emphasis');
            return `<span class="fw-bold ${cls}">${sign}${tx.currency} ${tx.amount_formatted}</span>`;
        }

        function statusBadge(tx) {
            const map = {
                credit: 'bg-success-subtle text-success border-success-subtle',
                debit: 'bg-danger-subtle text-danger border-danger-subtle',
                reserve: 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                release: 'bg-info-subtle text-info-emphasis border-info-subtle',
            };
            const cls = map[tx.direction] || 'bg-light text-dark';
            return `<span class="badge border ${cls}">${tx.direction_label}</span>`;
        }

        async function fetchWalletData(page = 1) {
            if (isFetching) return;
            isFetching = true;
            currentPage = page;

            elErrorAlert.classList.add('d-none');
            elRefreshSpinner.classList.remove('d-none');
            elSkeleton.classList.remove('d-none');

            const params = new URLSearchParams({
                page: String(page),
                search: elSearch.value.trim(),
                type: elType.value,
                date_range: elDateRange.value,
                date_from: elDateFrom.value,
                date_to: elDateTo.value,
            });

            try {
                const res = await fetch(`${dataUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (!data.success) throw new Error('Invalid response');

                // Update balances
                document.getElementById('availableBalanceDisplay').textContent = `${data.wallet.currency} ${data.wallet.available_formatted}`;
                document.getElementById('reservedBalanceDisplay').textContent = `${data.wallet.currency} ${data.wallet.reserved_formatted}`;
                document.getElementById('totalBalanceDisplay').textContent = `${data.wallet.currency} ${data.wallet.total_formatted}`;

                // Update overview
                document.getElementById('ovTotalTx').textContent = data.overview.total_transactions;
                document.getElementById('ovActiveRes').textContent = data.overview.active_reservations;
                document.getElementById('ovInitPay').textContent = data.overview.verified_initial_payments;
                document.getElementById('ovLastActivity').textContent = data.overview.last_activity;

                renderTransactions(data.transactions, data.pagination, data.overview.total_transactions);
            } catch (err) {
                elErrorAlert.classList.remove('d-none');
                elErrorAlert.classList.add('d-flex');
            } finally {
                isFetching = false;
                elRefreshSpinner.classList.add('d-none');
                elSkeleton.classList.add('d-none');
            }
        }

        function renderTransactions(items, pag, totalAllTx) {
            elTableBody.innerHTML = '';
            elMobileWrap.innerHTML = '';
            elEmptyWallet.classList.add('d-none');
            elNoResults.classList.add('d-none');
            elPagBar.classList.add('d-none');

            if (items.length === 0) {
                elDesktopWrap.classList.add('d-none');
                elPagSummary.textContent = '';
                if (totalAllTx === 0 && !hasActiveFilters()) {
                    elEmptyWallet.classList.remove('d-none');
                } else {
                    elNoResults.classList.remove('d-none');
                }
                return;
            }

            elDesktopWrap.classList.remove('d-none');
            elPagSummary.textContent = `Showing ${pag.from}–${pag.to} of ${pag.total}`;

            items.forEach(tx => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        <div class="fw-semibold text-dark">${tx.type_label}</div>
                        <div class="small text-muted">${tx.notes}</div>
                    </td>
                    <td class="small text-muted">${tx.created_at_formatted}</td>
                    <td class="small fw-semibold">${tx.booking_reference || '—'}</td>
                    <td class="text-end">${amountHtml(tx)}</td>
                    <td>${statusBadge(tx)}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 view-tx-btn" data-id="${tx.id}">Details</button>
                    </td>
                `;
                elTableBody.appendChild(tr);

                const card = document.createElement('div');
                card.className = 'tx-mobile-card';
                card.innerHTML = `
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <div>
                            <div class="fw-semibold text-dark">${tx.type_label}</div>
                            <div class="small text-muted">${tx.created_at_formatted}</div>
                        </div>
                        <div class="text-end">${amountHtml(tx)}</div>
                    </div>
                    <div class="small text-muted mb-2">${tx.notes}</div>
                    <div class="d-flex justify-content-between align-items-center">
                        <div>${statusBadge(tx)} <span class="small ms-1 text-muted">${tx.booking_reference || ''}</span></div>
                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 view-tx-btn" data-id="${tx.id}">Details</button>
                    </div>
                `;
                elMobileWrap.appendChild(card);
            });

            if (pag.last_page > 1) {
                elPagBar.classList.remove('d-none');
                elPageIndicator.textContent = `Page ${pag.current_page} of ${pag.last_page}`;
                elPrevBtn.disabled = pag.current_page <= 1;
                elNextBtn.disabled = pag.current_page >= pag.last_page;
            }
        }

        async function openTxModal(id) {
            const modalEl = document.getElementById('txDetailsModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            const body = document.getElementById('txDetailsModalBody');
            body.innerHTML = '<div class="text-center py-4"><div class="spinner-border spinner-border-sm text-warning" role="status"></div></div>';
            modal.show();

            try {
                const res = await fetch(`${txDetailBaseUrl}/${id}`, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                const tx = data.transaction;
                body.innerHTML = `
                    <div class="list-group list-group-flush small">
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Reference</span><span class="fw-semibold">${tx.reference}</span></div>
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Type</span><span class="fw-semibold">${tx.type_label}</span></div>
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Amount</span>${amountHtml(tx)}</div>
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Status</span>${statusBadge(tx)}</div>
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Date &amp; Time</span><span>${tx.created_at_formatted}</span></div>
                        <div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Booking Reference</span><span>${tx.booking_reference || '—'}</span></div>
                        ${tx.payment_gateway ? `<div class="list-group-item d-flex justify-content-between px-0"><span class="text-muted">Payment Method</span><span>${tx.payment_gateway}</span></div>` : ''}
                        <div class="list-group-item px-0"><div class="text-muted mb-1">Description</div><div>${tx.notes}</div></div>
                    </div>
                `;
            } catch (e) {
                body.innerHTML = '<div class="alert alert-danger small mb-0">Unable to load transaction details. Please try again.</div>';
            }
        }

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-tx-btn');
            if (btn) openTxModal(btn.dataset.id);
        });

        elSearch.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => fetchWalletData(1), 300);
        });

        elType.addEventListener('change', () => fetchWalletData(1));

        elDateRange.addEventListener('change', function () {
            if (elDateRange.value === 'custom') {
                elCustomDates.classList.remove('d-none');
            } else {
                elCustomDates.classList.add('d-none');
                fetchWalletData(1);
            }
        });

        elDateFrom.addEventListener('change', () => { if (elDateRange.value === 'custom') fetchWalletData(1); });
        elDateTo.addEventListener('change', () => { if (elDateRange.value === 'custom') fetchWalletData(1); });

        elClearBtn.addEventListener('click', function () {
            elSearch.value = '';
            elType.value = '';
            elDateRange.value = 'all';
            elDateFrom.value = '';
            elDateTo.value = '';
            elCustomDates.classList.add('d-none');
            fetchWalletData(1);
        });

        elRefreshBtn.addEventListener('click', () => fetchWalletData(currentPage));
        elRetryBtn.addEventListener('click', () => fetchWalletData(currentPage));
        elPrevBtn.addEventListener('click', () => { if (currentPage > 1) fetchWalletData(currentPage - 1); });
        elNextBtn.addEventListener('click', () => fetchWalletData(currentPage + 1));

        // Mobile 3-card slider Prev/Next
        const cardsRow = document.querySelector('.wallet-cards-row');
        const cardPrev = document.getElementById('walletCardPrev');
        const cardNext = document.getElementById('walletCardNext');
        const cardCounter = document.getElementById('walletCardCounter');
        let cardIdx = 0;

        function updateCardSliderUI() {
            if (!cardPrev || !cardNext || !cardCounter) return;
            cardCounter.textContent = `${cardIdx + 1} / 3`;
            cardPrev.disabled = cardIdx <= 0;
            cardNext.disabled = cardIdx >= 2;
        }

        if (cardsRow && cardPrev && cardNext) {
            cardPrev.addEventListener('click', () => {
                if (cardIdx > 0) {
                    cardIdx--;
                    cardsRow.scrollTo({ left: cardIdx * cardsRow.clientWidth, behavior: 'smooth' });
                    updateCardSliderUI();
                }
            });
            cardNext.addEventListener('click', () => {
                if (cardIdx < 2) {
                    cardIdx++;
                    cardsRow.scrollTo({ left: cardIdx * cardsRow.clientWidth, behavior: 'smooth' });
                    updateCardSliderUI();
                }
            });
            cardsRow.addEventListener('scroll', () => {
                if (cardsRow.clientWidth > 0) {
                    const idx = Math.round(cardsRow.scrollLeft / cardsRow.clientWidth);
                    if (idx !== cardIdx && idx >= 0 && idx <= 2) {
                        cardIdx = idx;
                        updateCardSliderUI();
                    }
                }
            }, { passive: true });
        }

        fetchWalletData(1);
    })();
    </script>
</body>
</html>
