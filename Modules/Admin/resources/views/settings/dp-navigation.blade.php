@extends('admin::layouts.app')

@section('title', 'Delivery Person Navigation Settings')

@push('styles')
<style>
    .dpn-header {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF8E5 55%, #FEF3C7 100%);
        border: 1px solid #FDE68A;
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(255, 198, 41, 0.14);
    }
    .dpn-option-card {
        background: #FFFFFF;
        border: 2px solid #E2E8F0;
        border-radius: 16px;
        padding: 1.15rem;
        cursor: pointer;
        transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        height: 100%;
    }
    .dpn-option-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.06);
    }
    .dpn-option-card.is-selected {
        border-color: #FFC629;
        background: #FFFDF5;
        box-shadow: 0 8px 22px rgba(255, 198, 41, 0.18);
    }
    .dpn-icon-box {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-3">
    <div class="dpn-header p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1" style="color: #171717;">Delivery Person Navigation Settings</h4>
                <div class="small text-muted">Choose how Delivery Persons navigate to assigned Stores.</div>
            </div>
            <div class="small text-muted text-end">
                <div>Last Updated: <strong id="dpnUpdatedAt">{{ $updatedAt ?: 'Default' }}</strong></div>
                <div>Updated By: <strong id="dpnUpdatedBy">{{ $updatedBy ?: 'System' }}</strong></div>
            </div>
        </div>
    </div>

    <div id="dpnAlert" class="alert d-none py-2 small mb-3" role="status"></div>

    <form id="dpnForm">
        @csrf
        <input type="hidden" id="dpnModeInput" name="mode" value="{{ $mode }}">

        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6 col-xl-3">
                <div class="dpn-option-card {{ $mode === 'disabled' ? 'is-selected' : '' }}" data-mode="disabled">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="dpn-icon-box" style="background: #FEE2E2; color: #DC2626;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </span>
                        <h6 class="fw-bold mb-0">Navigation Disabled</h6>
                    </div>
                    <p class="small text-muted mb-2">Hide all navigation maps, buttons, and GPS routing from Delivery Persons.</p>
                    <span class="badge bg-light text-dark border">Disabled</span>
                </div>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <div class="dpn-option-card {{ $mode === 'external' ? 'is-selected' : '' }}" data-mode="external">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="dpn-icon-box" style="background: #EFF6FF; color: #3B82F6;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </span>
                        <h6 class="fw-bold mb-0">Google Maps Navigation</h6>
                    </div>
                    <p class="small text-muted mb-2">Delivery Persons open directions in Google Maps.</p>
                    <span class="badge bg-light text-dark border">Google Maps Only</span>
                </div>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <div class="dpn-option-card {{ $mode === 'internal' ? 'is-selected' : '' }}" data-mode="internal">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="dpn-icon-box" style="background: #ECFDF5; color: #16A34A;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                        </span>
                        <h6 class="fw-bold mb-0">Fresh Go Navigation</h6>
                    </div>
                    <p class="small text-muted mb-2">Delivery Persons view maps and driving directions directly inside Fresh Go.</p>
                    <span class="badge bg-light text-dark border">Fresh Go Navigation Only</span>
                </div>
            </div>

            <div class="col-12 col-md-6 col-xl-3">
                <div class="dpn-option-card {{ $mode === 'both' ? 'is-selected' : '' }}" data-mode="both">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="dpn-icon-box" style="background: #F5F3FF; color: #8B5CF6;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
                        </span>
                        <h6 class="fw-bold mb-0">Both Systems — Comparison Mode</h6>
                    </div>
                    <p class="small text-muted mb-2">Delivery Persons can switch between Google Maps and Fresh Go Navigation.</p>
                    <span class="badge bg-light text-dark border">Comparison Mode</span>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <span id="dpnUnsavedBadge" class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-none">Unsaved changes</span>
            <div class="d-flex gap-2 ms-auto">
                <button type="button" id="dpnResetBtn" class="btn btn-sm btn-outline-secondary">Reset</button>
                <button type="submit" id="dpnSaveBtn" class="btn btn-sm btn-warning fw-bold px-3">Save Navigation Settings</button>
            </div>
        </div>
    </form>

    <!-- Navigation System Health -->
    <div class="card border-0 shadow-sm rounded-4 p-3">
        <h6 class="fw-bold mb-3">Navigation System Health</h6>
        <div class="row g-2 small">
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">Google Maps</div><div class="fw-semibold text-success">{{ $health['google_maps'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">Fresh Go Map Library</div><div class="fw-semibold text-success">{{ $health['leaflet_library'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">Map Tile Provider</div><div class="fw-semibold">{{ $health['tile_provider'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">Routing Provider</div><div class="fw-semibold text-truncate">{{ $health['routing_provider'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">Store Coordinates</div><div class="fw-semibold">{{ $health['store_coordinates'] }}</div></div></div>
            <div class="col-6 col-md-4"><div class="p-2 rounded-3 bg-light border"><div class="text-muted">GPS Support</div><div class="fw-semibold">{{ $health['gps_support'] }}</div></div></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    let savedMode = @json($mode);
    const input = document.getElementById('dpnModeInput');
    const unsaved = document.getElementById('dpnUnsavedBadge');
    const alertBox = document.getElementById('dpnAlert');
    const saveBtn = document.getElementById('dpnSaveBtn');

    function selectCard(mode) {
        input.value = mode;
        document.querySelectorAll('.dpn-option-card').forEach(c => {
            c.classList.toggle('is-selected', c.dataset.mode === mode);
        });
        unsaved.classList.toggle('d-none', mode === savedMode);
    }

    document.querySelectorAll('.dpn-option-card').forEach(card => {
        card.addEventListener('click', () => selectCard(card.dataset.mode));
    });

    document.getElementById('dpnResetBtn').addEventListener('click', () => selectCard(savedMode));

    document.getElementById('dpnForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
        alertBox.classList.add('d-none');

        try {
            const res = await fetch(@json(route('admin.settings.dp-navigation.update')), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ mode: input.value }),
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') throw new Error(data.message || 'Save failed.');
            savedMode = data.mode;
            unsaved.classList.add('d-none');
            document.getElementById('dpnUpdatedAt').textContent = data.updated_at;
            document.getElementById('dpnUpdatedBy').textContent = data.updated_by;
            alertBox.className = 'alert alert-success py-2 small mb-3';
            alertBox.textContent = data.message;
        } catch (ex) {
            alertBox.className = 'alert alert-danger py-2 small mb-3';
            alertBox.textContent = ex.message || 'Unable to save settings.';
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Save Navigation Settings';
        }
    });
});
</script>
@endpush
