@extends('admin::layouts.app')

@section('content')
<style>
    .mi-page { background: #F8FAFC; color: #171717; }
    .mi-header {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 55%, #FEF3C7 100%);
        border: 1px solid #FDE68A;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(255, 198, 41, 0.14);
    }
    .mi-kpi-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 1rem 1.1rem;
        position: relative;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
    .mi-kpi-bar { position: absolute; top: 0; left: 0; right: 0; height: 4px; }
    .mi-kpi-label { color: #475569; font-size: 0.78rem; font-weight: 600; margin-top: 2px; }
    .mi-kpi-val { color: #171717; font-size: 1.32rem; font-weight: 800; line-height: 1.25; margin-top: 4px; }
    .mi-kpi-sub { color: #64748B; font-size: 0.72rem; margin-top: 3px; }
    .mi-section-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
        overflow: hidden;
    }
    .mi-row-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.52rem 0;
        border-bottom: 1px solid #F1F5F9;
        color: #475569;
        font-size: 0.86rem;
    }
    .mi-row-item strong { color: #171717; font-weight: 700; }
    .mi-table thead th {
        background: #F8FAFC;
        color: #171717;
        font-weight: 700;
        font-size: 0.8rem;
        border-bottom: 2px solid #E2E8F0;
        white-space: nowrap;
    }
    .mi-table tbody td {
        color: #171717;
        font-size: 0.85rem;
        vertical-align: middle;
    }
    @media print {
        .mi-no-print, .sidebar, .navbar, header, nav, .btn, select, input { display: none !important; }
        .mi-page { background: #FFFFFF !important; padding: 0 !important; }
        .mi-section-card, .mi-kpi-card, .mi-header { box-shadow: none !important; border: 1px solid #CBD5E1 !important; }
    }
</style>

<div class="container-fluid py-3 mi-page">
    {{-- Header --}}
    <div class="mi-header p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="badge rounded-pill text-dark fw-bold mb-2" style="background: #FFC629;">Reports &amp; Analytics</span>
            <h1 class="h4 fw-bold mb-1" style="color: #171717;">My Income Report</h1>
            <p class="small mb-0" style="color: #475569;">Track Fresh Go business income across In-House and Vendor Stores.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="miBasis" class="form-select form-select-sm rounded-3 fw-semibold" style="width: auto; color: #171717;">
                <option value="earned" @selected($report['basis'] === 'earned')>Earned / Accrual View</option>
                <option value="cash" @selected($report['basis'] === 'cash')>Cash / Collected View</option>
            </select>
            <select id="miCurrency" class="form-select form-select-sm rounded-3 fw-semibold" style="width: auto; color: #171717;">
                @foreach($currencies as $cur)
                    <option value="{{ $cur }}" @selected($report['currency'] === $cur)>{{ $cur }}</option>
                @endforeach
            </select>
            <button type="button" id="miFinalReportBtn" class="btn btn-sm rounded-pill px-3 fw-bold text-dark mi-no-print" style="background: #FFC629;">
                Final Report
            </button>
            <button type="button" id="miPreviewBtn" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-bold mi-no-print">
                Preview Report
            </button>
            <button type="button" id="miPrintBtn" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-bold mi-no-print">
                Print Report
            </button>
            <a href="{{ route('admin.reports.my-income.export', ['period_type' => $report['period']['type'], 'date' => $report['period']['date'], 'month' => $report['period']['month'], 'year' => $report['period']['year'], 'currency' => $report['currency'], 'basis' => $report['basis']]) }}"
               id="miExportBtn" class="btn btn-sm btn-dark rounded-pill px-3 fw-bold mi-no-print">
                Export CSV
            </a>
        </div>
    </div>

    {{-- Clean Month & Filter Toolbar --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3" style="background: #FFFDF7; border: 1px solid #FDE68A !important;">
        <div class="card-body p-3">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4">
                    <div class="fw-bold fs-6" style="color: #171717;" id="miMonthLabel">{{ $report['period']['month_label'] }}</div>
                    <div class="small" style="color: #475569;">In-House + Vendor + Unclassified = Contribution After Recorded Costs.</div>
                </div>
                <div class="col-lg-8 d-flex flex-wrap justify-content-lg-end gap-2 mi-no-print">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Period Type">
                        <button type="button" class="btn btn-outline-dark mi-period-btn {{ $report['period']['type'] === 'daily' ? 'active' : '' }}" data-period="daily">Daily</button>
                        <button type="button" class="btn btn-outline-dark mi-period-btn {{ $report['period']['type'] === 'monthly' ? 'active' : '' }}" data-period="monthly">Monthly</button>
                        <button type="button" class="btn btn-outline-dark mi-period-btn {{ $report['period']['type'] === 'yearly' ? 'active' : '' }}" data-period="yearly">Yearly</button>
                    </div>
                    <button type="button" id="miPrevBtn" class="btn btn-sm btn-outline-dark rounded-3" data-val="{{ $report['period']['prev_value'] }}">&lsaquo; Prev</button>
                    <input type="date" id="miDateInput" class="form-control form-control-sm rounded-3 fw-semibold {{ $report['period']['type'] === 'daily' ? '' : 'd-none' }}" style="width: auto; color: #171717;" value="{{ $report['period']['date'] }}">
                    <input type="month" id="miMonthInput" class="form-control form-control-sm rounded-3 fw-semibold {{ $report['period']['type'] === 'monthly' ? '' : 'd-none' }}" style="width: auto; color: #171717;" value="{{ $report['period']['month'] }}">
                    <select id="miYearInput" class="form-select form-select-sm rounded-3 fw-semibold {{ $report['period']['type'] === 'yearly' ? '' : 'd-none' }}" style="width: auto; color: #171717;">
                        @for($y = (int) now()->format('Y') + 1; $y >= (int) now()->format('Y') - 5; $y--)
                            <option value="{{ $y }}" @selected((int) $report['period']['year'] === $y)>{{ $y }}</option>
                        @endfor
                    </select>
                    <button type="button" id="miNextBtn" class="btn btn-sm btn-outline-dark rounded-3" data-val="{{ $report['period']['next_value'] }}">Next &rsaquo;</button>
                    <button type="button" id="miCurrentBtn" class="btn btn-sm rounded-3 fw-bold text-dark" style="background: #FFC629;" data-val="{{ $report['period']['current_value'] }}">Current</button>
                    <select id="miStoreType" class="form-select form-select-sm rounded-3" style="width: auto; color: #171717;">
                        <option value="all">All Store Types</option>
                        <option value="in_house">In-House Stores</option>
                        <option value="vendor">Vendor Stores</option>
                        <option value="unclassified">Unclassified Legacy</option>
                    </select>
                    <select id="miStoreId" class="form-select form-select-sm rounded-3" style="width: auto; color: #171717;">
                        <option value="">All Stores</option>
                        @foreach($stores as $st)
                            <option value="{{ $st->id }}">{{ $st->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" id="miResetBtn" class="btn btn-sm btn-outline-secondary rounded-3">Reset</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Summary KPI Cards --}}
    <div class="row g-2 mb-3">
        @foreach ([
            ['id' => 'kpiRecognized', 'label' => 'Recognized Revenue', 'val' => $report['summary']['total_recognized_revenue_formatted'], 'sub' => 'Earned booking value', 'bar' => '#3B82F6'],
            ['id' => 'kpiReceipts', 'label' => 'Verified Receipts', 'val' => $report['summary']['total_receipts_formatted'], 'sub' => 'Verified paid transactions', 'bar' => '#16A34A'],
            ['id' => 'kpiInHouse', 'label' => 'In-House Contribution', 'val' => $report['summary']['in_house_income_formatted'], 'sub' => 'Fresh Go owned stores', 'bar' => '#0EA5E9'],
            ['id' => 'kpiVendor', 'label' => 'Vendor Contribution', 'val' => $report['summary']['vendor_income_formatted'], 'sub' => 'After Vendor share', 'bar' => '#8B5CF6'],
            ['id' => 'kpiGatewayFees', 'label' => 'Payment Gateway Charges', 'val' => $report['summary']['gateway_fees_formatted'], 'sub' => 'Stripe & gateway fees', 'bar' => '#EF4444'],
            ['id' => 'kpiNet', 'label' => 'Contribution After Recorded Costs', 'val' => $report['summary']['net_business_income_formatted'], 'sub' => 'Excludes untracked overhead', 'bar' => '#171717'],
        ] as $kpi)
            <div class="col-12 col-sm-6 col-md-4">
                <div class="mi-kpi-card">
                    <div class="mi-kpi-bar" style="background: {{ $kpi['bar'] }};"></div>
                    <div class="mi-kpi-label" id="{{ $kpi['id'] }}Label">{{ $kpi['label'] }}</div>
                    <div class="mi-kpi-val" id="{{ $kpi['id'] }}">{{ $kpi['val'] }}</div>
                    <div class="mi-kpi-sub">{{ $kpi['sub'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Reconciliation Status Banner --}}
    <div id="miReconciliationBanner" class="alert border rounded-4 mb-3 py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2"
         style="background: {{ $report['reconciliation']['math_matches'] ? '#F0FDF4' : '#FEF2F2' }}; border-color: {{ $report['reconciliation']['math_matches'] ? '#86EFAC' : '#FCA5A5' }} !important; color: #171717;">
        <div class="small">
            <strong id="miReconStatus">{{ $report['reconciliation']['status_label'] }}</strong>
            <span class="ms-2 text-muted" id="miReconNote">{{ implode(' ', $report['reconciliation']['notes']) }}</span>
        </div>
    </div>

    {{-- Unclassified Store Records Banner --}}
    <div id="miUnclassifiedBanner" class="alert border rounded-4 mb-3 {{ ($report['unclassified']['bookings'] ?? 0) > 0 ? '' : 'd-none' }}"
         style="background: #FFF8E5; border-color: #F59E0B !important; color: #171717;">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small">
                <strong>Unclassified Store Records (<span id="ucBookings">{{ $report['unclassified']['bookings'] ?? 0 }}</span> bookings · <span id="ucContribution">{{ $report['unclassified']['contribution_formatted'] ?? 'GBP 0.00' }}</span>):</strong>
                Some Stores have no <code>in_house</code> or <code>vendor</code> classification yet, so their contribution is shown separately instead of being mixed into In-House or Vendor totals.
            </div>
            <a href="{{ route('admin.stores.index') }}" class="btn btn-sm btn-dark rounded-pill px-3 fw-semibold">Review Store Classification</a>
        </div>
    </div>

    {{-- In-House vs Vendor Side-by-Side Comparison --}}
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="mi-section-card h-100">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center py-3 px-3 border-bottom" style="color: #171717;">
                    <span>In-House Store Income</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Owned by Fresh Go</span>
                </div>
                <div class="card-body p-3">
                    <div class="mi-row-item"><span>Relevant Bookings</span><strong id="ihBookings">{{ $report['in_house']['bookings'] }}</strong></div>
                    <div class="mi-row-item"><span>Recognized Revenue</span><strong id="ihRevenue">{{ $report['in_house']['recognized_revenue_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Verified Receipts</span><strong id="ihReceipts">{{ $report['in_house']['verified_receipts_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Delivery Person Costs</span><strong id="ihDp">{{ $report['in_house']['dp_cost_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Payment Gateway Fees</span><strong id="ihFee">{{ $report['in_house']['gateway_fee_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Operating Expenses (Rent/Salaries)</span><span class="badge bg-light text-dark border">Not tracked</span></div>
                    <div class="d-flex justify-content-between pt-3 fw-bold fs-5" style="color: #171717;">
                        <span>In-House Contribution</span>
                        <span style="color: #16A34A;" id="ihNet">{{ $report['in_house']['contribution_formatted'] }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="mi-section-card h-100">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center py-3 px-3 border-bottom" style="color: #171717;">
                    <span>Vendor Store Income</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Partner Commission Model</span>
                </div>
                <div class="card-body p-3">
                    <div class="mi-row-item"><span>Relevant Bookings</span><strong id="vnBookings">{{ $report['vendor']['bookings'] }}</strong></div>
                    <div class="mi-row-item"><span>Recognized Revenue</span><strong id="vnRevenue">{{ $report['vendor']['recognized_revenue_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Verified Receipts</span><strong id="vnReceipts">{{ $report['vendor']['verified_receipts_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Vendor Store Share</span><strong id="vnShare">{{ $report['vendor']['store_share_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Delivery Person Costs</span><strong id="vnDp">{{ $report['vendor']['dp_cost_formatted'] }}</strong></div>
                    <div class="mi-row-item"><span>Payment Gateway Fees</span><strong id="vnFee">{{ $report['vendor']['gateway_fee_formatted'] }}</strong></div>
                    <div class="d-flex justify-content-between pt-3 fw-bold fs-5" style="color: #171717;">
                        <span>Vendor Contribution</span>
                        <span style="color: #4F46E5;" id="vnNet">{{ $report['vendor']['contribution_formatted'] }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Store-Wise Income Table --}}
    <div class="mi-section-card mb-3">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-3 border-bottom">
            <span class="fw-bold" style="color: #171717;">Store-Wise Income Breakdown</span>
            <input type="text" id="miSearch" class="form-control form-control-sm rounded-3" style="max-width: 240px; color: #171717;" placeholder="Search store name...">
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 mi-table" style="min-width: 820px;">
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Type</th>
                        <th>Bookings</th>
                        <th>Revenue</th>
                        <th>Store Share</th>
                        <th>Delivery Costs</th>
                        <th>Gateway Fees</th>
                        <th>Contribution</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="miStoreTableBody">
                    @forelse($report['stores'] as $s)
                        <tr>
                            <td class="fw-bold">{{ $s['store_name'] }}</td>
                            <td>
                                @php
                                    $tBadge = match($s['store_type']) {
                                        'in_house' => 'bg-success-subtle text-success border-success-subtle',
                                        'vendor' => 'bg-primary-subtle text-primary border-primary-subtle',
                                        default => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                    };
                                @endphp
                                <span class="badge border rounded-pill px-2 py-1 {{ $tBadge }}">{{ $s['store_type_label'] }}</span>
                            </td>
                            <td>{{ $s['bookings'] }}</td>
                            <td class="fw-semibold">{{ $s['revenue_formatted'] }}</td>
                            <td>{{ $s['store_share_formatted'] }}</td>
                            <td>{{ $s['dp_cost_formatted'] }}</td>
                            <td>{{ $s['gateway_fee_formatted'] }}</td>
                            <td class="fw-bold">{{ $s['contribution_formatted'] }}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 mi-store-detail-btn" data-store-id="{{ $s['store_id'] }}">
                                    View Breakdown
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center py-4 text-muted">No store income records for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Booking Performance, Payments, Delivery Person & Store Payouts --}}
    <div class="row g-3 mt-1 mb-3">
        <div class="col-xl-6">
            <div class="mi-section-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0" style="color: #171717;">Booking Performance</h2>
                    <span class="badge bg-light text-dark border">Finalized ≠ Paid</span>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-3"><div class="p-2 rounded-3 bg-light text-center"><div class="small text-muted">Created</div><div class="fw-bold fs-5" id="miBkCreated">{{ $report['booking_summary']['created_count'] }}</div></div></div>
                    <div class="col-3"><div class="p-2 rounded-3 bg-light text-center"><div class="small text-muted">Finalized</div><div class="fw-bold fs-5 text-primary" id="miBkFinalized">{{ $report['booking_summary']['finalized_count'] }}</div></div></div>
                    <div class="col-3"><div class="p-2 rounded-3 bg-light text-center"><div class="small text-muted">Completed</div><div class="fw-bold fs-5 text-success" id="miBkCompleted">{{ $report['booking_summary']['completed_count'] }}</div></div></div>
                    <div class="col-3"><div class="p-2 rounded-3 bg-light text-center"><div class="small text-muted">Cancelled</div><div class="fw-bold fs-5 text-danger" id="miBkCancelled">{{ $report['booking_summary']['cancelled_count'] }}</div></div></div>
                </div>
                <div class="mi-row-item"><span>Gross Sales (Before Discounts)</span><strong id="miGrossSales">{{ $report['summary']['gross_sales_before_discounts_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Discounts Applied</span><strong class="text-success" id="miDiscountsApplied">-{{ $report['summary']['discounts_applied_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Stripe Verified</span><strong id="miPayStripe">{{ $report['payments_summary']['stripe_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>PayPal Verified</span><strong id="miPayPaypal">{{ $report['payments_summary']['paypal_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Cash on Delivery (Verified)</span><strong id="miPayCod">{{ $report['payments_summary']['cod_verified_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Pending Payments</span><strong id="miPayPending">{{ $report['payments_summary']['pending_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Refunds Issued</span><strong class="text-danger" id="miPayRefunds">{{ $report['payments_summary']['refunds_formatted'] }}</strong></div>
                <div class="mi-row-item border-0"><span>Payment Gateway Fees</span><strong id="miPayFees">{{ $report['payments_summary']['gateway_fees_formatted'] }}</strong></div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="mi-section-card p-3 p-md-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h6 fw-bold mb-0" style="color: #171717;">Delivery Person &amp; Store Payouts</h2>
                    <span class="badge bg-light text-dark border">Earnings vs Settled</span>
                </div>
                <div class="mi-row-item"><span>Collection Jobs (<span id="miDpColCount">{{ $report['delivery_person_summary']['collection_jobs_count'] }}</span>)</span><strong id="miDpColAmt">{{ $report['delivery_person_summary']['collection_earnings_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Final Delivery Jobs (<span id="miDpFinCount">{{ $report['delivery_person_summary']['final_delivery_jobs_count'] }}</span>)</span><strong id="miDpFinAmt">{{ $report['delivery_person_summary']['final_delivery_earnings_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Total Delivery Person Earnings</span><strong id="miDpTotal">{{ $report['delivery_person_summary']['total_earnings_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Delivery Person Settled Payouts</span><strong id="miDpSettled">{{ $report['delivery_person_summary']['settled_payouts_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Delivery Person Outstanding Liability</span><strong id="miDpLiability">{{ $report['delivery_person_summary']['outstanding_liability_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Vendor Store Share Earned</span><strong id="miStShare">{{ $report['store_payouts_summary']['vendor_share_earned_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Store Settled Payouts</span><strong id="miStSettled">{{ $report['store_payouts_summary']['settled_payouts_formatted'] }}</strong></div>
                <div class="mi-row-item"><span>Store Outstanding Liability</span><strong id="miStLiability">{{ $report['store_payouts_summary']['outstanding_liability_formatted'] }}</strong></div>
                <div class="mi-row-item border-0"><span>Other Operating Expenses (Rent / Salaries)</span><strong class="text-muted">Not Tracked</strong></div>
            </div>
        </div>
    </div>
    {{-- Payment Gateway Charges Section --}}
    <div class="mi-section-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h6 fw-bold mb-0" style="color: #171717;">Payment Gateway Charges</h2>
                <div class="small text-muted">Actual recorded Stripe &amp; PayPal processing fees (missing fees are never treated as zero).</div>
            </div>
        </div>
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light"><div class="small text-muted">Stripe Fees</div><div class="fw-bold" id="miGwStripeFee">{{ $report['payments_summary']['stripe_fee_formatted'] }}</div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light"><div class="small text-muted">PayPal Fees</div><div class="fw-bold" id="miGwPaypalFee">{{ $report['payments_summary']['paypal_fee_formatted'] }}</div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light"><div class="small text-muted">Total Gateway Charges</div><div class="fw-bold text-danger" id="miGwTotalFee">{{ $report['payments_summary']['gateway_fees_formatted'] }}</div></div></div>
            <div class="col-6 col-md-3"><div class="p-2 rounded-3 bg-light"><div class="small text-muted">Missing Fee Data</div><div class="fw-bold text-warning-emphasis" id="miGwMissingCount">{{ $report['payments_summary']['missing_fee_count'] }}</div></div></div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mi-table mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Booking #</th>
                        <th>Provider</th>
                        <th>Transaction Ref</th>
                        <th>Gross Payment</th>
                        <th>Gateway Fee</th>
                        <th>Net Settlement</th>
                        <th>Fee Status</th>
                    </tr>
                </thead>
                <tbody id="miGwTableBody">
                    @forelse($report['payments_summary']['gateway_transactions'] as $gt)
                        <tr>
                            <td>{{ $gt['date'] }}</td>
                            <td>#{{ $gt['booking_id'] }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $gt['provider'] }}</span></td>
                            <td class="small text-muted">{{ $gt['reference'] }}</td>
                            <td class="fw-semibold">{{ $gt['gross_formatted'] }}</td>
                            <td class="{{ $gt['fee_status'] === 'unavailable' ? 'text-warning-emphasis' : 'text-danger fw-semibold' }}">{{ $gt['fee_formatted'] }}</td>
                            <td class="fw-bold">{{ $gt['net_formatted'] }}</td>
                            <td>
                                @if($gt['fee_status'] === 'verified')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Verified</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">Fee Not Yet Available</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center py-3 text-muted">No online gateway transactions for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Preview Report Modal --}}
<div class="modal fade" id="miPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom" style="background: #FFFDF5;">
                <div>
                    <h5 class="modal-title fw-bold mb-0" style="color: #171717;">Fresh Go — Business Income &amp; Expense Preview</h5>
                    <div class="small" style="color: #475569;" id="miPreviewSub"></div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-dark rounded-pill px-3" onclick="window.print()">Print</button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-3 p-md-4" id="miPreviewBody">Loading...</div>
        </div>
    </div>
</div>

{{-- Store Detail Drilldown Modal --}}
<div class="modal fade" id="miStoreDetailModal" tabindex="-1" aria-labelledby="miDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom" style="background: #FFFDF5;">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="miDetailTitle" style="color: #171717;">Store Income Breakdown</h5>
                    <div class="small" style="color: #475569;" id="miDetailSub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4" id="miDetailBody">Loading...</div>
        </div>
    </div>
</div>

<script>
(function () {
    const state = {
        period_type: '{{ $report['period']['type'] }}',
        date: '{{ $report['period']['date'] }}',
        month: '{{ $report['period']['month'] }}',
        year: '{{ $report['period']['year'] }}',
        currency: '{{ $report['currency'] }}',
        basis: '{{ $report['basis'] }}',
        store_type: 'all',
        store_id: '',
        search: '',
    };

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function typeBadge(type, label) {
        const map = {
            in_house: 'bg-success-subtle text-success border-success-subtle',
            vendor: 'bg-primary-subtle text-primary border-primary-subtle',
            unclassified: 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
        };
        return `<span class="badge border rounded-pill px-2 py-1 ${map[type] || map.unclassified}">${esc(label)}</span>`;
    }

    let reportAbortController = null;
    async function refreshReport() {
        if (reportAbortController) reportAbortController.abort();
        reportAbortController = new AbortController();
        const params = new URLSearchParams(state);
        document.getElementById('miExportBtn').href = `{{ route('admin.reports.my-income.export') }}?${params}`;
        const res = await fetch(`{{ route('admin.reports.my-income') }}?${params}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: reportAbortController.signal
        });
        const json = await res.json();
        if (!json.success) return;
        const r = json.report;

        document.getElementById('miMonthLabel').textContent = r.period.label || r.period.month_label;
        if (r.reconciliation) {
            const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setText('miReconStatus', r.reconciliation.status_label);
            setText('miReconNote', (r.reconciliation.notes || []).join(' '));
            const banner = document.getElementById('miReconciliationBanner');
            if (banner) {
                banner.style.background = r.reconciliation.math_matches ? '#F0FDF4' : '#FEF2F2';
                banner.style.borderColor = r.reconciliation.math_matches ? '#86EFAC' : '#FCA5A5';
            }
        }
        if (r.summary) {
            const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
            setText('kpiRecognizedLabel', r.basis === 'cash' ? 'Cash Receipts (Collected)' : 'Recognized Revenue');
            setText('kpiNetLabel', r.basis === 'cash' ? 'Net Cash Movement' : 'Contribution After Recorded Costs');
            setText('kpiRecognized', r.summary.total_recognized_revenue_formatted);
            setText('kpiReceipts', r.summary.total_receipts_formatted);
            setText('kpiInHouse', r.summary.in_house_income_formatted);
            setText('kpiVendor', r.summary.vendor_income_formatted);
            setText('kpiGatewayFees', r.summary.gateway_fees_formatted);
            setText('kpiNet', r.summary.net_business_income_formatted);
            setText('miGrossSales', r.summary.gross_sales_before_discounts_formatted);
            setText('miDiscountsApplied', '-' + r.summary.discounts_applied_formatted);
        }
        document.getElementById('miDateInput').value = r.period.date;
        document.getElementById('miMonthInput').value = r.period.month;
        document.getElementById('miYearInput').value = r.period.year;
        document.getElementById('miDateInput').classList.toggle('d-none', r.period.type !== 'daily');
        document.getElementById('miMonthInput').classList.toggle('d-none', r.period.type !== 'monthly');
        document.getElementById('miYearInput').classList.toggle('d-none', r.period.type !== 'yearly');
        document.getElementById('miPrevBtn').dataset.val = r.period.prev_value;
        document.getElementById('miNextBtn').dataset.val = r.period.next_value;
        document.getElementById('miCurrentBtn').dataset.val = r.period.current_value;

        if (r.booking_summary) {
            document.getElementById('miBkCreated').textContent = r.booking_summary.created_count;
            document.getElementById('miBkFinalized').textContent = r.booking_summary.finalized_count;
            document.getElementById('miBkCompleted').textContent = r.booking_summary.completed_count;
            document.getElementById('miBkCancelled').textContent = r.booking_summary.cancelled_count;
        }
        if (r.payments_summary) {
            document.getElementById('miPayStripe').textContent = r.payments_summary.stripe_formatted;
            document.getElementById('miPayPaypal').textContent = r.payments_summary.paypal_formatted;
            document.getElementById('miPayCod').textContent = r.payments_summary.cod_verified_formatted;
            document.getElementById('miPayPending').textContent = r.payments_summary.pending_formatted;
            document.getElementById('miPayRefunds').textContent = r.payments_summary.refunds_formatted;
            document.getElementById('miPayFees').textContent = r.payments_summary.gateway_fees_formatted;
            document.getElementById('miGwStripeFee').textContent = r.payments_summary.stripe_fee_formatted;
            document.getElementById('miGwPaypalFee').textContent = r.payments_summary.paypal_fee_formatted;
            document.getElementById('miGwTotalFee').textContent = r.payments_summary.gateway_fees_formatted;
            document.getElementById('miGwMissingCount').textContent = r.payments_summary.missing_fee_count;
            const gwRows = r.payments_summary.gateway_transactions || [];
            document.getElementById('miGwTableBody').innerHTML = gwRows.length ? gwRows.map(gt => `
                <tr>
                    <td>${esc(gt.date)}</td>
                    <td>#${esc(gt.booking_id)}</td>
                    <td><span class="badge bg-light text-dark border">${esc(gt.provider)}</span></td>
                    <td class="small text-muted">${esc(gt.reference)}</td>
                    <td class="fw-semibold">${esc(gt.gross_formatted)}</td>
                    <td class="${gt.fee_status === 'unavailable' ? 'text-warning-emphasis' : 'text-danger fw-semibold'}">${esc(gt.fee_formatted)}</td>
                    <td class="fw-bold">${esc(gt.net_formatted)}</td>
                    <td>${gt.fee_status === 'verified' ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Verified</span>' : '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">Fee Not Yet Available</span>'}</td>
                </tr>`).join('') : '<tr><td colspan="8" class="text-center py-3 text-muted">No online gateway transactions for this period.</td></tr>';
        }
        if (r.delivery_person_summary) {
            document.getElementById('miDpColCount').textContent = r.delivery_person_summary.collection_jobs_count;
            document.getElementById('miDpColAmt').textContent = r.delivery_person_summary.collection_earnings_formatted;
            document.getElementById('miDpFinCount').textContent = r.delivery_person_summary.final_delivery_jobs_count;
            document.getElementById('miDpFinAmt').textContent = r.delivery_person_summary.final_delivery_earnings_formatted;
            document.getElementById('miDpTotal').textContent = r.delivery_person_summary.total_earnings_formatted;
            document.getElementById('miDpSettled').textContent = r.delivery_person_summary.settled_payouts_formatted;
            document.getElementById('miDpLiability').textContent = r.delivery_person_summary.outstanding_liability_formatted;
        }
        if (r.store_payouts_summary) {
            document.getElementById('miStShare').textContent = r.store_payouts_summary.vendor_share_earned_formatted;
            document.getElementById('miStSettled').textContent = r.store_payouts_summary.settled_payouts_formatted;
            document.getElementById('miStLiability').textContent = r.store_payouts_summary.outstanding_liability_formatted;
        }

        const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        const ucBanner = document.getElementById('miUnclassifiedBanner');
        if (ucBanner) ucBanner.classList.toggle('d-none', !(r.unclassified && r.unclassified.bookings > 0));
        setText('ucBookings', r.unclassified?.bookings ?? 0);
        setText('ucContribution', r.unclassified?.contribution_formatted ?? '');

        setText('ihBookings', r.in_house.bookings);
        setText('ihRevenue', r.in_house.recognized_revenue_formatted);
        setText('ihReceipts', r.in_house.verified_receipts_formatted);
        setText('ihDp', r.in_house.dp_cost_formatted);
        setText('ihFee', r.in_house.gateway_fee_formatted);
        setText('ihNet', r.in_house.contribution_formatted);

        setText('vnBookings', r.vendor.bookings);
        setText('vnRevenue', r.vendor.recognized_revenue_formatted);
        setText('vnReceipts', r.vendor.verified_receipts_formatted);
        setText('vnShare', r.vendor.store_share_formatted);
        setText('vnDp', r.vendor.dp_cost_formatted);
        setText('vnFee', r.vendor.gateway_fee_formatted);
        setText('vnNet', r.vendor.contribution_formatted);

        const tbody = document.getElementById('miStoreTableBody');
        tbody.innerHTML = r.stores.length ? r.stores.map(s => `
            <tr>
                <td class="fw-bold">${esc(s.store_name)}</td>
                <td>${typeBadge(s.store_type, s.store_type_label)}</td>
                <td>${s.bookings}</td>
                <td class="fw-semibold">${esc(s.revenue_formatted)}</td>
                <td>${esc(s.store_share_formatted)}</td>
                <td>${esc(s.dp_cost_formatted)}</td>
                <td>${esc(s.gateway_fee_formatted)}</td>
                <td class="fw-bold">${esc(s.contribution_formatted)}</td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-dark rounded-pill px-3 mi-store-detail-btn" data-store-id="${s.store_id}">
                        View Breakdown
                    </button>
                </td>
            </tr>`).join('') : '<tr><td colspan="9" class="text-center py-4 text-muted">No store income records for this period.</td></tr>';
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.mi-store-detail-btn');
        if (!btn) return;
        const storeId = btn.dataset.storeId;
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('miStoreDetailModal'));
        const body = document.getElementById('miDetailBody');
        body.innerHTML = '<div class="text-center py-4 text-muted">Loading booking breakdown...</div>';
        modal.show();

        const params = new URLSearchParams({
            period_type: state.period_type,
            date: state.date,
            month: state.month,
            year: state.year,
            currency: state.currency,
            basis: state.basis
        });
        const res = await fetch(`/admin/reports/my-income/stores/${storeId}?${params}`, { headers: { 'Accept': 'application/json' } });
        const json = await res.json();
        const d = json.detail;
        document.getElementById('miDetailTitle').textContent = d.store?.store_name || 'Store Breakdown';
        document.getElementById('miDetailSub').textContent = `${d.period.month_label} · ${d.currency} · ${d.basis.toUpperCase()} View`;

        const rows = (d.bookings || []).map(b => `
            <tr>
                <td class="fw-semibold">${esc(b.reference)}</td>
                <td>${esc(b.date)}</td>
                <td>${esc(b.store_type_label)}</td>
                <td>${esc(b.revenue_formatted)}</td>
                <td>${esc(b.store_share_formatted)}</td>
                <td>${esc(b.dp_cost_formatted)}</td>
                <td>${esc(b.gateway_fee_formatted)}</td>
                <td class="fw-bold">${esc(b.contribution_formatted)}</td>
            </tr>`).join('') || '<tr><td colspan="8" class="text-center py-3 text-muted">No bookings found.</td></tr>';

        body.innerHTML = `<div class="table-responsive"><table class="table table-sm align-middle mi-table" style="min-width:720px;">
            <thead><tr><th>Booking</th><th>Date</th><th>Classification</th><th>Revenue</th><th>Store Share</th><th>DP Costs</th><th>Fees</th><th>Contribution</th></tr></thead>
            <tbody>${rows}</tbody></table></div>`;
    });

    function applyPeriodValue(val) {
        if (!val) return;
        if (state.period_type === 'daily') state.date = val;
        else if (state.period_type === 'yearly') state.year = val;
        else state.month = val;
        refreshReport();
    }

    document.querySelectorAll('.mi-period-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.mi-period-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            state.period_type = btn.dataset.period;
            refreshReport();
        });
    });

    ['miPrevBtn', 'miNextBtn', 'miCurrentBtn'].forEach(id => {
        document.getElementById(id).addEventListener('click', function () {
            applyPeriodValue(this.dataset.val);
        });
    });
    document.getElementById('miDateInput').addEventListener('change', function () { state.date = this.value; refreshReport(); });
    document.getElementById('miMonthInput').addEventListener('change', function () { state.month = this.value; refreshReport(); });
    document.getElementById('miYearInput').addEventListener('change', function () { state.year = this.value; refreshReport(); });
    document.getElementById('miPrintBtn').addEventListener('click', () => window.print());
    async function openFinalPreview() {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('miPreviewModal'));
        document.getElementById('miPreviewBody').innerHTML = 'Loading preview...';
        modal.show();
        const params = new URLSearchParams(state);
        const res = await fetch(`{{ route('admin.reports.my-income') }}?${params}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const json = await res.json();
        if (!json.success) return;
        const r = json.report;
        document.getElementById('miPreviewSub').textContent = `${r.period.label} (${r.period.type.toUpperCase()}) • ${r.currency} • ${r.basis.toUpperCase()}`;
        document.getElementById('miPreviewBody').innerHTML = `
            <div class="row g-3 mb-3">
                <div class="col-md-3"><div class="p-3 rounded-3 border bg-light"><div class="small text-muted">Verified Receipts</div><div class="fw-bold fs-5">${esc(r.summary.total_receipts_formatted)}</div></div></div>
                <div class="col-md-3"><div class="p-3 rounded-3 border bg-light"><div class="small text-muted">In-House Income</div><div class="fw-bold fs-5 text-success">${esc(r.summary.in_house_income_formatted)}</div></div></div>
                <div class="col-md-3"><div class="p-3 rounded-3 border bg-light"><div class="small text-muted">Vendor Store Income</div><div class="fw-bold fs-5 text-primary">${esc(r.summary.vendor_income_formatted)}</div></div></div>
                <div class="col-md-3"><div class="p-3 rounded-3 border bg-light"><div class="small text-muted">Net Contribution</div><div class="fw-bold fs-5">${esc(r.summary.net_business_income_formatted)}</div></div></div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <h6 class="fw-bold">Bookings &amp; Payments</h6>
                    <div class="mi-row-item"><span>Created / Finalized / Completed / Cancelled</span><strong>${r.booking_summary.created_count} / ${r.booking_summary.finalized_count} / ${r.booking_summary.completed_count} / ${r.booking_summary.cancelled_count}</strong></div>
                    <div class="mi-row-item"><span>Stripe / PayPal / COD</span><strong>${esc(r.payments_summary.stripe_formatted)} / ${esc(r.payments_summary.paypal_formatted)} / ${esc(r.payments_summary.cod_verified_formatted)}</strong></div>
                    <div class="mi-row-item"><span>Refunds / Gateway Fees</span><strong>${esc(r.payments_summary.refunds_formatted)} / ${esc(r.payments_summary.gateway_fees_formatted)}</strong></div>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-bold">Delivery Person &amp; Store Payouts</h6>
                    <div class="mi-row-item"><span>Delivery Person Earnings (Collection + Final)</span><strong>${esc(r.delivery_person_summary.total_earnings_formatted)}</strong></div>
                    <div class="mi-row-item"><span>Delivery Person Settled / Liability</span><strong>${esc(r.delivery_person_summary.settled_payouts_formatted)} / ${esc(r.delivery_person_summary.outstanding_liability_formatted)}</strong></div>
                    <div class="mi-row-item"><span>Vendor Store Share / Settled / Liability</span><strong>${esc(r.store_payouts_summary.vendor_share_earned_formatted)} / ${esc(r.store_payouts_summary.settled_payouts_formatted)} / ${esc(r.store_payouts_summary.outstanding_liability_formatted)}</strong></div>
                </div>
            </div>
            <hr class="my-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <h6 class="fw-bold">Final Income Statement</h6>
                    <div class="mi-row-item"><span>Recognized Revenue</span><strong>${esc(r.summary.total_recognized_revenue_formatted)}</strong></div>
                    <div class="mi-row-item"><span>LESS Vendor Store Share</span><strong>-${esc(r.summary.vendor_share_formatted)}</strong></div>
                    <div class="mi-row-item"><span>LESS Delivery Person Earnings</span><strong>-${esc(r.summary.dp_costs_formatted)}</strong></div>
                    <div class="mi-row-item"><span>LESS Payment Gateway Charges</span><strong>-${esc(r.summary.gateway_fees_formatted)}</strong></div>
                    <div class="mi-row-item"><span>Other Operating Expenses</span><strong class="text-muted">Not Tracked</strong></div>
                    <div class="mi-row-item border-0"><span><strong>Final Contribution After Recorded Costs</strong></span><strong class="text-success">${esc(r.summary.net_business_income_formatted)}</strong></div>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-bold">Reconciliation &amp; Data Notes</h6>
                    <div class="small text-muted mb-2">Contribution calculated using recorded costs; untracked operating expenses are excluded.</div>
                    <div class="mi-row-item"><span>Unclassified Store Bookings</span><strong>${r.unclassified.bookings}</strong></div>
                    <div class="mi-row-item"><span>Missing Gateway Fee Transactions</span><strong>${r.payments_summary.missing_fee_count}</strong></div>
                    <div class="mi-row-item border-0"><span>Outstanding Receivables</span><strong>${esc(r.summary.outstanding_receivables_formatted)}</strong></div>
                </div>
            </div>`;
    }
    document.getElementById('miPreviewBtn').addEventListener('click', openFinalPreview);
    document.getElementById('miFinalReportBtn').addEventListener('click', openFinalPreview);
    document.getElementById('miCurrency').addEventListener('change', function () { state.currency = this.value; refreshReport(); });
    document.getElementById('miBasis').addEventListener('change', function () { state.basis = this.value; refreshReport(); });
    document.getElementById('miStoreType').addEventListener('change', function () { state.store_type = this.value; refreshReport(); });
    document.getElementById('miStoreId').addEventListener('change', function () { state.store_id = this.value; refreshReport(); });
    document.getElementById('miResetBtn').addEventListener('click', () => {
        state.month = '{{ $report['period']['current_month'] }}';
        state.store_type = 'all';
        state.store_id = '';
        state.search = '';
        document.getElementById('miStoreType').value = 'all';
        document.getElementById('miStoreId').value = '';
        document.getElementById('miSearch').value = '';
        refreshReport();
    });
    let t = null;
    document.getElementById('miSearch').addEventListener('input', function () {
        clearTimeout(t);
        t = setTimeout(() => { state.search = this.value; refreshReport(); }, 250);
    });
})();
</script>
@endsection
