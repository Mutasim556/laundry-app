@extends('admin::layouts.app')

@section('content')
<link href="{{ asset('admin/dist/libs/select2/dist/css/select2.min.css') }}" rel="stylesheet" />
<style>
    .fg-disc-page { background: #F8FAFC; color: #171717; }
    .fg-disc-header {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 55%, #FEF3C7 100%);
        border: 1px solid #FDE68A;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(255, 198, 41, 0.14);
    }
    .fg-disc-kpi {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        padding: 0.9rem 1rem;
        position: relative;
        overflow: hidden;
        height: 100%;
    }
    .fg-disc-kpi-bar { position: absolute; top: 0; left: 0; right: 0; height: 4px; }
    .fg-disc-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .fg-disc-table thead th {
        background: #F8FAFC;
        color: #171717;
        font-weight: 700;
        font-size: 0.78rem;
        white-space: nowrap;
        border-bottom: 2px solid #E2E8F0;
    }
    .fg-disc-table tbody td { font-size: 0.84rem; vertical-align: middle; color: #171717; }
    .fg-stepper {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.5rem;
        margin-bottom: 1rem;
    }
    .fg-step-pill {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.55rem 0.75rem;
        border-radius: 12px;
        border: 1px solid #E2E8F0;
        background: #F8FAFC;
        color: #64748B;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
    }
    .fg-step-pill.active {
        background: #FFF8E5;
        border-color: #FFC629;
        color: #171717;
    }
    .fg-step-pill.done {
        background: #F0FDF4;
        border-color: #86EFAC;
        color: #166534;
    }
    .fg-step-num {
        width: 22px;
        height: 22px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #E2E8F0;
        color: #171717;
        font-size: 0.75rem;
        font-weight: 700;
        flex-shrink: 0;
    }
    .fg-step-pill.active .fg-step-num { background: #FFC629; }
    .fg-step-pill.done .fg-step-num { background: #16A34A; color: #FFFFFF; }
    .fg-target-card {
        border: 1px solid #E2E8F0;
        border-radius: 14px;
        padding: 0.85rem 1rem;
        background: #FFFFFF;
    }
    .select2-container--default .select2-selection--multiple,
    .select2-container--default .select2-selection--single {
        border: 1px solid #CBD5E1;
        border-radius: 10px;
        min-height: 38px;
    }
    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #FFF8E5;
        border: 1px solid #FFC629;
        color: #171717;
        border-radius: 999px;
        padding: 2px 10px;
        font-size: 0.78rem;
        font-weight: 600;
    }
</style>

<div class="container-fluid py-3 fg-disc-page">
    {{-- Header --}}
    <div class="fg-disc-header p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="badge rounded-pill text-dark fw-bold mb-2" style="background: #FFC629;">Service Management</span>
            <h1 class="h4 fw-bold mb-1" style="color: #171717;">Discounts &amp; Promotions</h1>
            <p class="small mb-0" style="color: #475569;">Manage special offers across Fresh Go Services, Categories and Items.</p>
        </div>
        <button type="button" id="discCreateBtn" class="btn btn-dark rounded-pill px-4 fw-bold">
            <i data-feather="plus" style="width: 16px; height: 16px;" class="me-1"></i> Create Discount
        </button>
    </div>

    {{-- Summary KPIs --}}
    <div class="row g-2 mb-3">
        @foreach([
            ['id' => 'sumTotal', 'label' => 'Total Discounts', 'val' => $summary['total'], 'bar' => '#3B82F6'],
            ['id' => 'sumActive', 'label' => 'Currently Active', 'val' => $summary['active'], 'bar' => '#16A34A'],
            ['id' => 'sumScheduled', 'label' => 'Scheduled', 'val' => $summary['scheduled'], 'bar' => '#8B5CF6'],
            ['id' => 'sumExpired', 'label' => 'Expired', 'val' => $summary['expired'], 'bar' => '#F59E0B'],
            ['id' => 'sumInactive', 'label' => 'Inactive', 'val' => $summary['inactive'], 'bar' => '#64748B'],
            ['id' => 'sumSavings', 'label' => 'Total Customer Savings', 'val' => $summary['total_savings_formatted'], 'bar' => '#171717'],
        ] as $k)
            <div class="col-6 col-md-4 col-lg-2">
                <div class="fg-disc-kpi">
                    <div class="fg-disc-kpi-bar" style="background: {{ $k['bar'] }};"></div>
                    <div class="small fw-semibold text-muted">{{ $k['label'] }}</div>
                    <div class="fs-5 fw-bold mt-1" id="{{ $k['id'] }}">{{ $k['val'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Filter Bar + Table --}}
    <div class="fg-disc-card p-3 p-md-4">
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-md-4">
                <input type="text" id="discSearch" class="form-control form-control-sm rounded-3" placeholder="Search discount name or description...">
            </div>
            <div class="col-6 col-md-3">
                <select id="discStatusFilter" class="form-select form-select-sm rounded-3">
                    <option value="all">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="scheduled">Scheduled</option>
                    <option value="expired">Expired</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select id="discTargetFilter" class="form-select form-select-sm rounded-3">
                    <option value="all">All Target Types</option>
                    <option value="service">Services</option>
                    <option value="category">Item Categories</option>
                    <option value="item">Items</option>
                </select>
            </div>
            <div class="col-md-2 text-md-end">
                <button type="button" id="discRefreshBtn" class="btn btn-sm btn-outline-dark rounded-3 w-100">Refresh</button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle fg-disc-table mb-0" style="min-width: 960px;">
                <thead>
                    <tr>
                        <th>Discount Name</th>
                        <th>Type</th>
                        <th>Value</th>
                        <th>Targets</th>
                        <th>Start</th>
                        <th>End</th>
                        <th>Effective Status</th>
                        <th>Usage</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="discTableBody">
                    <tr><td colspan="9" class="text-center py-4 text-muted">Loading promotions...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- 3-Step Create / Edit Discount Modal --}}
<div class="modal fade" id="discModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" style="max-width: 920px;">
        <form id="discForm" class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom" style="background: #FFFDF5;">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="discModalTitle">Create Discount</h5>
                    <div class="small text-muted">100% Fresh Go funded — Store &amp; Delivery Person earnings remain unaffected.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <input type="hidden" id="discId" value="">
                <div id="discActiveWarn" class="alert alert-warning small py-2 d-none">
                    This discount is currently active. Edits will affect new bookings immediately while preserving existing booking snapshots.
                </div>
                <div id="discFormErrors" class="alert alert-danger small py-2 d-none"></div>

                {{-- 3-Step Progress Header --}}
                <div class="fg-stepper">
                    <div class="fg-step-pill active" data-step-nav="1"><span class="fg-step-num">1</span><span>Discount Details</span></div>
                    <div class="fg-step-pill" data-step-nav="2"><span class="fg-step-num">2</span><span>Apply Discount To</span></div>
                    <div class="fg-step-pill" data-step-nav="3"><span class="fg-step-num">3</span><span>Schedule &amp; Review</span></div>
                </div>

                {{-- STEP 1: DISCOUNT DETAILS --}}
                <div class="fg-wizard-step" data-step="1">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Discount Name *</label>
                            <input type="text" id="discName" class="form-control form-control-sm rounded-3" required maxlength="160" placeholder="e.g. Weekend Laundry Offer">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Priority (lower = higher)</label>
                            <input type="number" id="discPriority" class="form-control form-control-sm rounded-3" value="100" min="1" max="9999">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Description (Optional)</label>
                            <textarea id="discDesc" class="form-control form-control-sm rounded-3" rows="2" placeholder="Customer-facing or internal summary"></textarea>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold d-block">Discount Type *</label>
                            <div class="btn-group btn-group-sm w-100" role="group">
                                <button type="button" class="btn btn-outline-dark disc-type-btn active" data-type="percentage">Percentage (%)</button>
                                <button type="button" class="btn btn-outline-dark disc-type-btn" data-type="fixed">Fixed Amount</button>
                            </div>
                            <input type="hidden" id="discType" value="percentage">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Discount Value *</label>
                            <input type="number" id="discValue" class="form-control form-control-sm rounded-3" step="0.01" min="0.01" required placeholder="20">
                        </div>
                        <div class="col-md-2 d-none" id="discFixedScopeWrap">
                            <label class="form-label small fw-bold">Fixed Scope</label>
                            <select id="discFixedScope" class="form-select form-select-sm rounded-3">
                                <option value="per_line">Per Booking Line</option>
                                <option value="per_unit">Per Eligible Unit</option>
                            </select>
                        </div>
                        <div class="col-md-2" id="discCurrencyWrap">
                            <label class="form-label small fw-bold">Currency</label>
                            <select id="discCurrency" class="form-select form-select-sm rounded-3">
                                @foreach($currencies as $cur)
                                    <option value="{{ $cur }}" @selected($cur === $defaultCurrency)>{{ $cur }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- STEP 2: APPLY DISCOUNT TO --}}
                <div class="fg-wizard-step d-none" data-step="2">
                    <div class="small text-muted mb-2">
                        Choose one or more target groups. A booking line qualifies if it matches <strong>ANY</strong> enabled group, and each promotion applies at most once per line.
                    </div>
                    <div class="d-flex flex-column gap-3">
                        @foreach([
                            ['key' => 'service', 'title' => 'Services', 'modeId' => 'tgtServiceMode', 'selId' => 'tgtServiceIds', 'allLabel' => 'All Eligible Services (Current & Future)', 'rows' => $services],
                            ['key' => 'category', 'title' => 'Item Categories', 'modeId' => 'tgtCategoryMode', 'selId' => 'tgtCategoryIds', 'allLabel' => 'All Eligible Item Categories (Current & Future)', 'rows' => $categories],
                            ['key' => 'item', 'title' => 'Items', 'modeId' => 'tgtItemMode', 'selId' => 'tgtItemIds', 'allLabel' => 'All Eligible Items (Current & Future)', 'rows' => $items],
                        ] as $tg)
                            <div class="fg-target-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold small">
                                        {{ $tg['title'] }}
                                        <span class="badge bg-light text-dark border ms-1" id="{{ $tg['key'] }}CountBadge">Not Targeted</span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <button type="button" class="btn btn-outline-secondary tgt-mode-btn active" data-target="{{ $tg['key'] }}" data-mode="none">None</button>
                                            <button type="button" class="btn btn-outline-dark tgt-mode-btn" data-target="{{ $tg['key'] }}" data-mode="single">Single</button>
                                            <button type="button" class="btn btn-outline-dark tgt-mode-btn" data-target="{{ $tg['key'] }}" data-mode="multiple">Multiple</button>
                                            <button type="button" class="btn btn-outline-dark tgt-mode-btn" data-target="{{ $tg['key'] }}" data-mode="all">All</button>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0 tgt-clear-btn d-none" data-target="{{ $tg['key'] }}">Clear</button>
                                        <input type="hidden" id="{{ $tg['modeId'] }}" value="none">
                                    </div>
                                </div>
                                <div id="{{ $tg['key'] }}SelectWrap" class="d-none">
                                    <select id="{{ $tg['selId'] }}" class="form-select form-select-sm fg-select2" style="width: 100%;" data-placeholder="Search & select {{ strtolower($tg['title']) }}...">
                                        @foreach($tg['rows'] as $row)
                                            <option value="{{ $row->id }}">{{ $row->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="{{ $tg['key'] }}AllPill" class="d-none small fw-semibold px-3 py-2 rounded-3" style="background: #FFF8E5; border: 1px solid #FFC629; color: #171717;">
                                    {{ $tg['allLabel'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- STEP 3: SCHEDULE & REVIEW --}}
                <div class="fg-wizard-step d-none" data-step="3">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Start Date &amp; Time</label>
                            <input type="datetime-local" id="discStartsAt" class="form-control form-control-sm rounded-3">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">End Date &amp; Time</label>
                            <input type="datetime-local" id="discEndsAt" class="form-control form-control-sm rounded-3">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="discActive" checked>
                                <label class="form-check-label small fw-bold" for="discActive">Enable / Activate Discount</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Internal Notes</label>
                            <input type="text" id="discNotes" class="form-control form-control-sm rounded-3" placeholder="Optional internal notes">
                        </div>

                        {{-- Review Summary --}}
                        <div class="col-12">
                            <div class="p-3 rounded-3 border bg-light small" id="discReviewSummary"></div>
                        </div>

                        {{-- Live Preview Discount --}}
                        <div class="col-12">
                            <div class="p-3 rounded-3 border" style="background: #FFFDF5;">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <span class="fw-bold small">Preview Discount Calculation</span>
                                    <div class="d-flex gap-2 align-items-center">
                                        <select id="prevServiceId" class="form-select form-select-sm" style="width: auto;">
                                            @foreach($services as $sv)
                                                <option value="{{ $sv->id }}">{{ $sv->name }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" id="prevQty" class="form-control form-control-sm" value="2" min="1" style="width: 75px;">
                                        <button type="button" id="discPreviewBtn" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-bold">Preview Discount</button>
                                    </div>
                                </div>
                                <div id="discPreviewOut" class="small text-muted">Click Preview Discount to calculate server-verified savings.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top d-flex justify-content-between">
                <button type="button" id="discBackBtn" class="btn btn-sm btn-outline-secondary rounded-pill px-3 d-none">&lsaquo; Back</button>
                <div class="ms-auto d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="discNextBtn" class="btn btn-sm rounded-pill px-4 fw-bold text-dark" style="background: #FFC629;">Next &rsaquo;</button>
                    <button type="submit" id="discSaveBtn" class="btn btn-sm btn-dark rounded-pill px-4 fw-bold d-none">Save Discount</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- View Details Modal --}}
<div class="modal fade" id="discViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom" style="background: #FFFDF5;">
                <h5 class="modal-title fw-bold mb-0" id="discViewTitle">Discount Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="discViewBody">Loading...</div>
        </div>
    </div>
</div>

{{-- Delete / Archive Confirmation Modal --}}
<div class="modal fade" id="discDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold mb-0">Confirm Action</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small" id="discDeleteMsg">Are you sure you want to delete this discount?</div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="discConfirmDeleteBtn" class="btn btn-sm btn-danger rounded-pill px-3 fw-bold">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('admin/dist/libs/select2/dist/js/select2.full.min.js') }}"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const routes = {
        data: @json(route('admin.services.discounts.data')),
        store: @json(route('admin.services.discounts.store')),
        preview: @json(route('admin.services.discounts.preview')),
        base: @json(url('/admin/discounts')),
    };

    const targetConfig = {
        service: { label: 'Services', modeId: 'tgtServiceMode', selId: 'tgtServiceIds' },
        category: { label: 'Item Categories', modeId: 'tgtCategoryMode', selId: 'tgtCategoryIds' },
        item: { label: 'Items', modeId: 'tgtItemMode', selId: 'tgtItemIds' },
    };

    let currentStep = 1;

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function statusBadge(st) {
        const map = {
            active: 'bg-success-subtle text-success border-success-subtle',
            scheduled: 'bg-primary-subtle text-primary border-primary-subtle',
            expired: 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
            inactive: 'bg-secondary-subtle text-secondary border-secondary-subtle',
        };
        return `<span class="badge border rounded-pill px-2 py-1 ${map[st] || map.inactive}">${esc(st.toUpperCase())}</span>`;
    }

    function goToStep(step) {
        currentStep = step;
        document.querySelectorAll('.fg-wizard-step').forEach(el => {
            el.classList.toggle('d-none', Number(el.dataset.step) !== step);
        });
        document.querySelectorAll('.fg-step-pill').forEach(el => {
            const s = Number(el.dataset.stepNav);
            el.classList.toggle('active', s === step);
            el.classList.toggle('done', s < step);
        });
        document.getElementById('discBackBtn').classList.toggle('d-none', step === 1);
        document.getElementById('discNextBtn').classList.toggle('d-none', step === 3);
        document.getElementById('discSaveBtn').classList.toggle('d-none', step !== 3);

        if (step === 3) {
            renderReviewSummary();
        }
    }

    document.querySelectorAll('.fg-step-pill').forEach(p => {
        p.addEventListener('click', () => goToStep(Number(p.dataset.stepNav)));
    });
    document.getElementById('discBackBtn').addEventListener('click', () => goToStep(Math.max(1, currentStep - 1)));
    document.getElementById('discNextBtn').addEventListener('click', () => goToStep(Math.min(3, currentStep + 1)));

    function setDiscountType(type) {
        document.getElementById('discType').value = type;
        document.querySelectorAll('.disc-type-btn').forEach(b => b.classList.toggle('active', b.dataset.type === type));
        document.getElementById('discFixedScopeWrap').classList.toggle('d-none', type !== 'fixed');
    }
    document.querySelectorAll('.disc-type-btn').forEach(btn => {
        btn.addEventListener('click', () => setDiscountType(btn.dataset.type));
    });

    function initSelect2ForTarget(key, isMultiple) {
        const cfg = targetConfig[key];
        const sel = document.getElementById(cfg.selId);
        if (window.jQuery && jQuery.fn.select2) {
            const $sel = jQuery(sel);
            if ($sel.hasClass('select2-hidden-accessible')) {
                $sel.select2('destroy');
            }
            sel.multiple = isMultiple;
            $sel.select2({
                dropdownParent: jQuery('#discModal'),
                width: '100%',
                placeholder: sel.dataset.placeholder || 'Search...',
                allowClear: true,
            }).off('change.fgCount').on('change.fgCount', () => updateTargetBadge(key));
        } else {
            sel.multiple = isMultiple;
        }
    }

    function updateTargetBadge(key) {
        const cfg = targetConfig[key];
        const mode = document.getElementById(cfg.modeId).value;
        const badge = document.getElementById(`${key}CountBadge`);
        const clearBtn = document.querySelector(`.tgt-clear-btn[data-target="${key}"]`);
        if (mode === 'none') {
            badge.textContent = 'Not Targeted';
            clearBtn?.classList.add('d-none');
        } else if (mode === 'all') {
            badge.textContent = 'All Selected';
            clearBtn?.classList.remove('d-none');
        } else {
            const cnt = document.getElementById(cfg.selId).selectedOptions.length;
            badge.textContent = `${cnt} Selected`;
            clearBtn?.classList.toggle('d-none', cnt === 0);
        }
    }

    function setTargetMode(key, mode, selectedIds = null) {
        const cfg = targetConfig[key];
        document.getElementById(cfg.modeId).value = mode;
        document.querySelectorAll(`.tgt-mode-btn[data-target="${key}"]`).forEach(b => {
            b.classList.toggle('active', b.dataset.mode === mode);
        });

        const wrap = document.getElementById(`${key}SelectWrap`);
        const allPill = document.getElementById(`${key}AllPill`);
        const sel = document.getElementById(cfg.selId);

        if (mode === 'none') {
            wrap.classList.add('d-none');
            allPill.classList.add('d-none');
            Array.from(sel.options).forEach(o => o.selected = false);
        } else if (mode === 'all') {
            wrap.classList.add('d-none');
            allPill.classList.remove('d-none');
            Array.from(sel.options).forEach(o => o.selected = false);
        } else {
            wrap.classList.remove('d-none');
            allPill.classList.add('d-none');
            initSelect2ForTarget(key, mode === 'multiple');
            if (Array.isArray(selectedIds)) {
                Array.from(sel.options).forEach(o => { o.selected = selectedIds.includes(Number(o.value)); });
                if (window.jQuery && jQuery.fn.select2) {
                    jQuery(sel).trigger('change.select2');
                }
            }
        }
        updateTargetBadge(key);
    }

    document.querySelectorAll('.tgt-mode-btn').forEach(btn => {
        btn.addEventListener('click', () => setTargetMode(btn.dataset.target, btn.dataset.mode));
    });
    document.querySelectorAll('.tgt-clear-btn').forEach(btn => {
        btn.addEventListener('click', () => setTargetMode(btn.dataset.target, 'none'));
    });

    function collectTargets() {
        const groups = [];
        Object.keys(targetConfig).forEach(key => {
            const cfg = targetConfig[key];
            const mode = document.getElementById(cfg.modeId).value;
            if (mode === 'none') return;
            const ids = mode === 'all' ? [] : Array.from(document.getElementById(cfg.selId).selectedOptions).map(o => Number(o.value));
            groups.push({ target_type: key, selection_mode: mode, target_ids: ids });
        });
        return groups;
    }

    function renderReviewSummary() {
        const name = document.getElementById('discName').value || '—';
        const type = document.getElementById('discType').value;
        const val = document.getElementById('discValue').value || '0';
        const cur = document.getElementById('discCurrency').value;
        const scope = document.getElementById('discFixedScope').value === 'per_unit' ? 'Per Eligible Unit' : 'Per Booking Line';
        const valTxt = type === 'percentage' ? `${val}% OFF` : `${cur} ${val} OFF (${scope})`;
        const targets = collectTargets().map(g => `${targetConfig[g.target_type].label}: ${g.selection_mode === 'all' ? 'All' : g.target_ids.length + ' selected'}`).join(' · ') || 'None selected';
        const start = document.getElementById('discStartsAt').value || 'Immediate';
        const end = document.getElementById('discEndsAt').value || 'No Expiry';
        const active = document.getElementById('discActive').checked ? 'Enabled' : 'Disabled (Inactive)';

        document.getElementById('discReviewSummary').innerHTML = `
            <div class="fw-bold mb-2">Review Summary</div>
            <div class="row g-2">
                <div class="col-md-6"><strong>Name:</strong> ${esc(name)}</div>
                <div class="col-md-6"><strong>Offer:</strong> ${esc(valTxt)}</div>
                <div class="col-md-12"><strong>Targets:</strong> ${esc(targets)}</div>
                <div class="col-md-6"><strong>Schedule:</strong> ${esc(start)} &rarr; ${esc(end)}</div>
                <div class="col-md-6"><strong>Status:</strong> ${esc(active)}</div>
            </div>`;
    }

    function formatLocalLabel(isoVal, fallback) {
        if (!isoVal) return fallback || '—';
        const dt = new Date(isoVal);
        if (isNaN(dt.getTime())) return fallback || '—';
        return dt.toLocaleString(undefined, { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
    }

    async function loadDiscounts() {
        const params = new URLSearchParams({
            search: document.getElementById('discSearch').value,
            status: document.getElementById('discStatusFilter').value,
            target_type: document.getElementById('discTargetFilter').value,
        });
        const res = await fetch(`${routes.data}?${params}`, { headers: { 'Accept': 'application/json' } });
        const json = await res.json();
        if (!json.success) return;

        const s = json.summary;
        document.getElementById('sumTotal').textContent = s.total;
        document.getElementById('sumActive').textContent = s.active;
        document.getElementById('sumScheduled').textContent = s.scheduled;
        document.getElementById('sumExpired').textContent = s.expired;
        document.getElementById('sumInactive').textContent = s.inactive;
        document.getElementById('sumSavings').textContent = s.total_savings_formatted;

        const tbody = document.getElementById('discTableBody');
        tbody.innerHTML = json.data.length ? json.data.map(d => `
            <tr>
                <td><div class="fw-bold">${esc(d.name)}</div><div class="small text-muted">${esc(d.description || '')}</div></td>
                <td class="text-capitalize">${esc(d.discount_type)}</td>
                <td class="fw-bold">${esc(d.value_label)}</td>
                <td><span class="small">${esc(d.target_summary)}</span></td>
                <td class="small">${esc(formatLocalLabel(d.starts_at_iso, d.starts_at_label))}</td>
                <td class="small">${esc(formatLocalLabel(d.ends_at_iso, d.ends_at_label))}</td>
                <td>${statusBadge(d.effective_status)}</td>
                <td><span class="badge bg-light text-dark border">${d.usage_count}</span></td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 disc-view-btn" data-id="${d.id}">View</button>
                    <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-2 disc-edit-btn" data-id="${d.id}">Edit</button>
                    <button type="button" class="btn btn-sm ${d.is_active ? 'btn-outline-warning' : 'btn-outline-success'} rounded-pill px-2 disc-toggle-btn" data-id="${d.id}">
                        ${d.is_active ? 'Deactivate' : 'Activate'}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 disc-del-btn" data-id="${d.id}" data-used="${d.usage_count}">
                        ${d.usage_count > 0 ? 'Archive' : 'Delete'}
                    </button>
                </td>
            </tr>`).join('') : '<tr><td colspan="9" class="text-center py-4 text-muted">No discounts found.</td></tr>';
    }

    document.getElementById('discCreateBtn').addEventListener('click', () => {
        document.getElementById('discForm').reset();
        document.getElementById('discId').value = '';
        document.getElementById('discModalTitle').textContent = 'Create Discount';
        document.getElementById('discActiveWarn').classList.add('d-none');
        document.getElementById('discFormErrors').classList.add('d-none');
        document.getElementById('discActive').checked = true;
        setDiscountType('percentage');
        ['service', 'category', 'item'].forEach(k => setTargetMode(k, 'none'));
        goToStep(1);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('discModal')).show();
    });

    function toUtcIso(localVal) {
        if (!localVal) return null;
        const dt = new Date(localVal);
        return isNaN(dt.getTime()) ? localVal : dt.toISOString();
    }

    function toLocalInput(isoVal, fallbackVal) {
        if (!isoVal) return fallbackVal ? fallbackVal.replace(' ', 'T') : '';
        const dt = new Date(isoVal);
        if (isNaN(dt.getTime())) return fallbackVal ? fallbackVal.replace(' ', 'T') : '';
        const pad = n => String(n).padStart(2, '0');
        return `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}T${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
    }

    document.getElementById('discForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const errBox = document.getElementById('discFormErrors');
        errBox.classList.add('d-none');

        const id = document.getElementById('discId').value;
        const payload = {
            name: document.getElementById('discName').value,
            description: document.getElementById('discDesc').value,
            discount_type: document.getElementById('discType').value,
            discount_value: document.getElementById('discValue').value,
            fixed_scope: document.getElementById('discFixedScope').value,
            currency: document.getElementById('discCurrency').value,
            priority: document.getElementById('discPriority').value,
            starts_at: toUtcIso(document.getElementById('discStartsAt').value),
            ends_at: toUtcIso(document.getElementById('discEndsAt').value),
            notes: document.getElementById('discNotes').value,
            is_active: document.getElementById('discActive').checked,
            targets: collectTargets(),
        };

        const url = id ? `${routes.base}/${id}` : routes.store;
        const method = id ? 'PUT' : 'POST';
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!res.ok) {
            errBox.textContent = json.message || 'Validation failed. Please check Step 1, 2 & 3.';
            errBox.classList.remove('d-none');
            return;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('discModal')).hide();
        loadDiscounts();
    });

    document.getElementById('discPreviewBtn').addEventListener('click', async () => {
        const res = await fetch(routes.preview, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                service_id: document.getElementById('prevServiceId').value,
                quantity: document.getElementById('prevQty').value,
                discount_type: document.getElementById('discType').value,
                discount_value: document.getElementById('discValue').value || 0,
                fixed_scope: document.getElementById('discFixedScope').value,
                currency: document.getElementById('discCurrency').value,
            }),
        });
        const json = await res.json();
        const out = document.getElementById('discPreviewOut');
        if (!res.ok || !json.success) {
            out.innerHTML = `<span class="text-danger">${esc(json.message || 'Invalid preview inputs')}</span>`;
            return;
        }
        const p = json.preview;
        out.innerHTML = `<strong>${esc(p.service_name)}</strong> × ${p.quantity} · Original: <del>${esc(p.original_subtotal_formatted)}</del> · Savings: <strong class="text-success">-${esc(p.savings_formatted)}</strong> · Final: <strong>${esc(p.final_total_formatted)}</strong>`;
    });

    let pendingDeleteId = null;
    document.addEventListener('click', async (e) => {
        const editBtn = e.target.closest('.disc-edit-btn');
        if (editBtn) {
            const res = await fetch(`${routes.base}/${editBtn.dataset.id}`, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            if (!json.success) return;
            const d = json.discount;
            document.getElementById('discId').value = d.id;
            document.getElementById('discModalTitle').textContent = 'Edit Discount';
            document.getElementById('discActiveWarn').classList.toggle('d-none', d.effective_status !== 'active');
            document.getElementById('discFormErrors').classList.add('d-none');
            document.getElementById('discName').value = d.name;
            document.getElementById('discDesc').value = d.description || '';
            setDiscountType(d.discount_type);
            document.getElementById('discValue').value = d.discount_value;
            document.getElementById('discFixedScope').value = d.fixed_scope || 'per_line';
            document.getElementById('discCurrency').value = d.currency;
            document.getElementById('discPriority').value = d.priority;
            document.getElementById('discStartsAt').value = toLocalInput(d.starts_at_iso, d.starts_at);
            document.getElementById('discEndsAt').value = toLocalInput(d.ends_at_iso, d.ends_at);
            document.getElementById('discNotes').value = d.notes || '';
            document.getElementById('discActive').checked = !!d.is_active;

            ['service', 'category', 'item'].forEach(k => setTargetMode(k, 'none'));
            (d.targets || []).forEach(t => {
                setTargetMode(t.target_type, t.selection_mode, t.target_ids || []);
            });
            goToStep(1);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('discModal')).show();
            return;
        }

        const viewBtn = e.target.closest('.disc-view-btn');
        if (viewBtn) {
            const res = await fetch(`${routes.base}/${viewBtn.dataset.id}`, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            if (!json.success) return;
            const d = json.discount;
            document.getElementById('discViewTitle').textContent = d.name;
            const logs = (d.audit_logs || []).map(l => `<li class="small">${esc(l.action)} · ${esc(l.created_at)}</li>`).join('') || '<li class="small text-muted">No logs</li>';
            document.getElementById('discViewBody').innerHTML = `
                <div class="mb-2">${statusBadge(d.effective_status)} <strong class="ms-2">${esc(d.value_label)}</strong></div>
                <div class="small mb-2"><strong>Targets:</strong> ${esc(d.target_summary)}</div>
                <div class="small mb-2"><strong>Schedule:</strong> ${esc(d.starts_at_label)} &rarr; ${esc(d.ends_at_label)}</div>
                <div class="small mb-3"><strong>Bookings Used:</strong> ${d.usage_count}</div>
                <h6 class="fw-bold small">Audit History</h6><ul class="mb-0">${logs}</ul>`;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('discViewModal')).show();
            return;
        }

        const toggleBtn = e.target.closest('.disc-toggle-btn');
        if (toggleBtn) {
            await fetch(`${routes.base}/${toggleBtn.dataset.id}/toggle-status`, {
                method: 'PATCH',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            loadDiscounts();
            return;
        }

        const delBtn = e.target.closest('.disc-del-btn');
        if (delBtn) {
            pendingDeleteId = delBtn.dataset.id;
            const used = Number(delBtn.dataset.used || 0) > 0;
            document.getElementById('discDeleteMsg').textContent = used
                ? 'This discount has been used in bookings and will be archived to preserve financial history.'
                : 'Are you sure you want to delete this discount?';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('discDeleteModal')).show();
        }
    });

    document.getElementById('discConfirmDeleteBtn').addEventListener('click', async () => {
        if (!pendingDeleteId) return;
        await fetch(`${routes.base}/${pendingDeleteId}`, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        pendingDeleteId = null;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('discDeleteModal')).hide();
        loadDiscounts();
    });

    document.getElementById('discSearch').addEventListener('input', loadDiscounts);
    document.getElementById('discStatusFilter').addEventListener('change', loadDiscounts);
    document.getElementById('discTargetFilter').addEventListener('change', loadDiscounts);
    document.getElementById('discRefreshBtn').addEventListener('click', loadDiscounts);

    loadDiscounts();
})();
</script>
@endsection
