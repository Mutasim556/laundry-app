@extends('admin::layouts.app')

@section('title', 'Delivery Person Management - Admin Panel')

@section('content')
<style>
    .dp-page { background: #F8FAFC; color: #171717; overflow-x: hidden; padding-bottom: 4.5rem; }
    .dp-header {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 55%, #FEF3C7 100%);
        border: 1px solid #FDE68A;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(255, 198, 41, 0.14);
    }
    .dp-kpi-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 1rem 1.15rem;
        position: relative;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        transition: transform 0.16s ease, box-shadow 0.16s ease;
    }
    .dp-kpi-card:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15, 23, 42, 0.07); }
    .dp-kpi-bar { position: absolute; top: 0; left: 0; right: 0; height: 4px; }
    .dp-kpi-icon {
        width: 40px; height: 40px; border-radius: 12px;
        display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    }
    .dp-surface {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .dp-table thead th {
        background: #F8FAFC;
        color: #171717;
        font-weight: 700;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        border-bottom: 2px solid #E2E8F0;
        white-space: nowrap;
        padding: 0.75rem 0.9rem;
    }
    .dp-table tbody td {
        padding: 0.8rem 0.9rem;
        font-size: 0.85rem;
        color: #171717;
        vertical-align: middle;
    }
    .dp-table tbody tr:hover { background: #FFFDF7; }
    .dp-mobile-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 1rem;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
</style>

<div class="container-fluid py-3 px-2 px-md-4 dp-page">
    {{-- 1. Compact Header --}}
    <div class="dp-header p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="badge rounded-pill text-dark fw-bold mb-2" style="background: #FFC629;">Operations</span>
            <h1 class="h4 fw-bold mb-1" style="color: #171717;">Delivery Person Management</h1>
            <p class="small mb-0" style="color: #475569;">Manage Delivery Persons, postcode coverage, assignments and earnings.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('admin.delivery-assignments.index') }}" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold d-inline-flex align-items-center gap-1">
                <i data-feather="navigation" style="width: 14px; height: 14px;"></i><span>Assignments</span>
            </a>
            <a href="{{ route('admin.delivery-payouts.index') }}" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold d-inline-flex align-items-center gap-1">
                <i data-feather="credit-card" style="width: 14px; height: 14px;"></i><span>Balances &amp; Payouts</span>
            </a>
            @can('create-delivery-persons', 'admin')
                <a href="{{ route('admin.delivery-persons.create') }}" class="btn btn-sm btn-dark rounded-pill px-3 fw-bold d-inline-flex align-items-center gap-1">
                    <i data-feather="plus" style="width: 15px; height: 15px;"></i><span>Add Delivery Person</span>
                </a>
            @endcan
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm small" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- 2. Compact KPI Dashboard (3 per row on desktop, 2 on tablet, 1 on mobile) --}}
    <div class="row g-3 mb-3">
        @foreach([
            ['label' => 'Total Delivery Persons', 'val' => $stats['total'], 'icon' => 'users', 'bar' => '#3B82F6', 'bg' => '#EFF6FF', 'fg' => '#2563EB'],
            ['label' => 'Active', 'val' => $stats['active'], 'icon' => 'check-circle', 'bar' => '#16A34A', 'bg' => '#F0FDF4', 'fg' => '#16A34A'],
            ['label' => 'Inactive', 'val' => $stats['inactive'], 'icon' => 'pause-circle', 'bar' => '#8B5CF6', 'bg' => '#F5F3FF', 'fg' => '#7C3AED'],
            ['label' => 'Assigned Now', 'val' => $stats['currently_assigned'], 'icon' => 'truck', 'bar' => '#F59E0B', 'bg' => '#FFFBEB', 'fg' => '#D97706'],
            ['label' => 'Completed Jobs', 'val' => $stats['completed_assignments'], 'icon' => 'package', 'bar' => '#16A34A', 'bg' => '#F0FDF4', 'fg' => '#15803D'],
            ['label' => 'Outstanding Balance', 'val' => $currencyService->formatMinor($stats['outstanding_balance_minor'], null, true), 'icon' => 'dollar-sign', 'bar' => '#171717', 'bg' => '#FFF8E5', 'fg' => '#B45309'],
        ] as $kpi)
            <div class="col-12 col-sm-6 col-md-4">
                <div class="dp-kpi-card d-flex align-items-center justify-content-between gap-3">
                    <div class="dp-kpi-bar" style="background: {{ $kpi['bar'] }};"></div>
                    <div>
                        <div class="small fw-semibold" style="color: #475569;">{{ $kpi['label'] }}</div>
                        <div class="fs-4 fw-bold mt-1" style="color: #171717;">{{ $kpi['val'] }}</div>
                    </div>
                    <span class="dp-kpi-icon" style="background: {{ $kpi['bg'] }}; color: {{ $kpi['fg'] }};">
                        <i data-feather="{{ $kpi['icon'] }}" style="width: 18px; height: 18px;"></i>
                    </span>
                </div>
            </div>
        @endforeach
    </div>

    {{-- 3. Clean Responsive Filter Toolbar --}}
    <div class="dp-surface p-3 mb-3">
        <form method="GET" action="{{ route('admin.delivery-persons.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label small fw-bold mb-1" style="color: #475569;">Search Delivery Person</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0"><i data-feather="search" style="width: 14px; height: 14px; color: #64748B;"></i></span>
                    <input type="text" name="q" value="{{ request('q') }}" class="form-control border-start-0" placeholder="Name, ID, email, phone...">
                </div>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-bold mb-1" style="color: #475569;">Status</label>
                <select name="work_status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" @selected(request('work_status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('work_status') === 'inactive')>Inactive</option>
                    <option value="suspended" @selected(request('work_status') === 'suspended')>Suspended</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-bold mb-1" style="color: #475569;">Assignment</label>
                <select name="assignment_state" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="assigned" @selected(request('assignment_state') === 'assigned')>Currently Assigned</option>
                    <option value="unassigned" @selected(request('assignment_state') === 'unassigned')>Unassigned</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-1">
                <label class="form-label small fw-bold mb-1" style="color: #475569;">Postcode</label>
                <select name="postcode" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach($coveredPostcodes as $pc)
                        <option value="{{ $pc }}" @selected(request('postcode') === $pc)>{{ $pc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-1">
                <label class="form-label small fw-bold mb-1" style="color: #475569;">Store</label>
                <select name="store_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach($stores as $st)
                        <option value="{{ $st->id }}" @selected((string) request('store_id') === (string) $st->id)>{{ $st->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm fw-bold text-dark rounded-3 flex-grow-1" style="background: #FFC629;">Apply</button>
                @if(request()->hasAny(['q', 'work_status', 'assignment_state', 'postcode', 'store_id']))
                    <a href="{{ route('admin.delivery-persons.index') }}" class="btn btn-sm btn-outline-secondary rounded-3">Clear</a>
                @endif
            </div>
        </form>
    </div>

    {{-- 4. Desktop / Tablet Compact Data Table --}}
    <div class="dp-surface d-none d-md-block">
        <div class="table-responsive">
            <table class="table align-middle dp-table mb-0" style="min-width: 820px;">
                <thead>
                    <tr>
                        <th>Delivery Person</th>
                        <th>Contact</th>
                        <th>Store / Coverage</th>
                        <th>Jobs</th>
                        <th>Outstanding Balance</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deliveryPersons as $person)
                        @php
                            $bal = $balances[$person->id];
                            $allPostcodes = $person->postcodes->pluck('postcode')->implode(', ');
                        @endphp
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    @if($person->profile_photo)
                                        <img src="{{ asset('storage/' . $person->profile_photo) }}" alt="{{ $person->full_name }}" class="rounded-circle border flex-shrink-0" style="width: 40px; height: 40px; object-fit: cover;">
                                    @else
                                        <span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 40px; height: 40px; background: #FFF8E5; color: #B45309; border: 1px solid #FDE68A;">
                                            {{ $person->initials }}
                                        </span>
                                    @endif
                                    <div>
                                        <a href="{{ route('admin.delivery-persons.show', $person) }}" class="fw-bold text-dark text-decoration-none d-block" style="font-size: 0.92rem;">{{ $person->full_name }}</a>
                                        <span class="badge bg-light text-dark border fw-semibold" style="font-size: 0.72rem;">{{ $person->code }}</span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-1" style="font-size: 0.82rem;">
                                    <i data-feather="mail" style="width: 13px; height: 13px; color: #64748B;"></i>
                                    <span class="text-truncate" style="max-width: 190px;" title="{{ $person->email }}">{{ $person->email }}</span>
                                </div>
                                <div class="d-flex align-items-center gap-1 mt-1" style="font-size: 0.8rem; color: #475569;">
                                    <i data-feather="phone" style="width: 13px; height: 13px; color: #64748B;"></i>
                                    <span>{{ $person->phone_display }}</span>
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold mb-1" style="font-size: 0.82rem;">{{ $person->store?->name ?? 'Unassigned Store' }}</div>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($person->postcodes->take(2) as $pc)
                                        <span class="badge bg-light text-dark border">{{ $pc->postcode }}</span>
                                    @endforeach
                                    @if($person->postcodes->count() > 2)
                                        <button type="button" class="badge bg-warning-subtle text-dark border border-warning-subtle"
                                                data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-placement="top"
                                                title="Assigned Postcodes" data-bs-content="{{ $allPostcodes }}">
                                            +{{ $person->postcodes->count() - 2 }} more
                                        </button>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill" style="width: fit-content;">
                                        Active: {{ $person->active_assignments_count }}
                                    </span>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" style="width: fit-content;">
                                        Done: {{ $person->completed_orders_count }}
                                    </span>
                                </div>
                            </td>
                            <td class="fw-bold text-nowrap" style="font-size: 0.94rem;">
                                {{ $currencyService->formatMinor($bal['outstanding_balance_minor'], $bal['currency'], true) }}
                            </td>
                            <td>
                                @php
                                    $stClass = match($person->work_status) {
                                        'active' => 'bg-success-subtle text-success border-success-subtle',
                                        'suspended' => 'bg-danger-subtle text-danger border-danger-subtle',
                                        default => 'bg-secondary-subtle text-secondary border-secondary-subtle',
                                    };
                                @endphp
                                <span class="badge border rounded-pill px-2 py-1 {{ $stClass }}">{{ ucfirst($person->work_status) }}</span>
                                <div class="small mt-1" style="color: #475569; font-size: 0.76rem;">{{ ucfirst(str_replace('_', ' ', $person->availability_status)) }}</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('admin.delivery-persons.show', $person) }}" class="btn btn-dark rounded-start-pill px-3 fw-semibold">View</a>
                                    <button type="button" class="btn btn-outline-dark dropdown-toggle dropdown-toggle-split rounded-end-pill px-2"
                                            data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                        <span class="visually-hidden">Actions</span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center gap-2 small" href="{{ route('admin.delivery-persons.show', $person) }}">
                                                <i data-feather="eye" style="width: 14px; height: 14px;"></i> View Profile
                                            </a>
                                        </li>
                                        @can('edit-delivery-persons', 'admin')
                                            <li>
                                                <a class="dropdown-item d-flex align-items-center gap-2 small" href="{{ route('admin.delivery-persons.edit', $person) }}">
                                                    <i data-feather="edit-2" style="width: 14px; height: 14px;"></i> Edit Profile
                                                </a>
                                            </li>
                                            <li>
                                                <form method="POST" action="{{ route('admin.delivery-persons.toggle-status', $person) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="dropdown-item d-flex align-items-center gap-2 small">
                                                        <i data-feather="{{ $person->work_status === 'active' ? 'pause' : 'play' }}" style="width: 14px; height: 14px;"></i>
                                                        {{ $person->work_status === 'active' ? 'Deactivate' : 'Activate' }}
                                                    </button>
                                                </form>
                                            </li>
                                        @endcan
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center gap-2 small" href="{{ route('admin.delivery-assignments.index', ['delivery_person_id' => $person->id]) }}">
                                                <i data-feather="navigation" style="width: 14px; height: 14px;"></i> View Assignments
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center gap-2 small" href="{{ route('admin.delivery-activity.index', ['delivery_person_id' => $person->id]) }}">
                                                <i data-feather="clock" style="width: 14px; height: 14px;"></i> View Activity
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center gap-2 small" href="{{ route('admin.delivery-payouts.index', ['delivery_person_id' => $person->id]) }}">
                                                <i data-feather="credit-card" style="width: 14px; height: 14px;"></i> View Earnings &amp; Balance
                                            </a>
                                        </li>
                                        @can('delete-delivery-persons', 'admin')
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="POST" action="{{ route('admin.delivery-persons.destroy', $person) }}" onsubmit="return confirm('Archive or delete {{ addslashes($person->full_name) }}? Historical assignments and ledger records are preserved.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger d-flex align-items-center gap-2 small">
                                                        <i data-feather="archive" style="width: 14px; height: 14px;"></i> Archive / Delete
                                                    </button>
                                                </form>
                                            </li>
                                        @endcan
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i data-feather="truck" style="width: 24px; height: 24px;" class="d-block mx-auto mb-2"></i>
                                No delivery persons found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($deliveryPersons->hasPages())
            <div class="p-3 border-top">
                {{ $deliveryPersons->links() }}
            </div>
        @endif
    </div>

    {{-- 5. Mobile Cards (< 768px) --}}
    <div class="d-md-none d-flex flex-column gap-3">
        @forelse($deliveryPersons as $person)
            @php $bal = $balances[$person->id]; @endphp
            <div class="dp-mobile-card">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        @if($person->profile_photo)
                            <img src="{{ asset('storage/' . $person->profile_photo) }}" alt="{{ $person->full_name }}" class="rounded-circle border" style="width: 40px; height: 40px; object-fit: cover;">
                        @else
                            <span class="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold" style="width: 40px; height: 40px; background: #FFF8E5; color: #B45309; border: 1px solid #FDE68A;">
                                {{ $person->initials }}
                            </span>
                        @endif
                        <div>
                            <div class="fw-bold">{{ $person->full_name }}</div>
                            <span class="badge bg-light text-dark border" style="font-size: 0.7rem;">{{ $person->code }}</span>
                        </div>
                    </div>
                    <span class="badge rounded-pill {{ $person->work_status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ ucfirst($person->work_status) }}</span>
                </div>
                <div class="small text-muted mb-2">
                    <div>{{ $person->store?->name ?? 'Unassigned Store' }}</div>
                    <div>{{ $person->email }} · {{ $person->phone_display }}</div>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom small mb-2">
                    <span>Active: <strong>{{ $person->active_assignments_count }}</strong> · Done: <strong>{{ $person->completed_orders_count }}</strong></span>
                    <span class="fw-bold fs-6">{{ $currencyService->formatMinor($bal['outstanding_balance_minor'], $bal['currency'], true) }}</span>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.delivery-persons.show', $person) }}" class="btn btn-sm btn-dark rounded-pill flex-grow-1 fw-semibold">View Profile</a>
                    @can('edit-delivery-persons', 'admin')
                        <a href="{{ route('admin.delivery-persons.edit', $person) }}" class="btn btn-sm btn-outline-dark rounded-pill px-3">Edit</a>
                    @endcan
                </div>
            </div>
        @empty
            <div class="dp-mobile-card text-center py-4 text-muted">No delivery persons found.</div>
        @endforelse
        @if($deliveryPersons->hasPages())
            <div class="pt-2">{{ $deliveryPersons->links() }}</div>
        @endif
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.feather) { window.feather.replace(); }
        if (window.bootstrap && bootstrap.Popover) {
            document.querySelectorAll('[data-bs-toggle="popover"]').forEach(el => new bootstrap.Popover(el));
        }
    });
</script>
@endsection
