@php
    $navMode = (string) (\Modules\Admin\Models\Setting::where('key', 'delivery_person_navigation_mode')->value('value') ?? 'external');
    if (! in_array($navMode, ['disabled', 'external', 'internal', 'both'], true)) {
        $navMode = 'external';
    }
    $store = $booking->assignedStore;
    $storeAddress = $store ? ($store->full_address ?: implode(', ', array_filter([$store->address_line_1, $store->city, $store->postcode]))) : '';
    $hasCoords = $store && $store->latitude !== null && $store->longitude !== null;
    $gmapsDestination = $hasCoords ? ($store->latitude . ',' . $store->longitude) : $storeAddress;
    $gmapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($gmapsDestination) . '&travelmode=driving';
@endphp

@if($store && $navMode !== 'disabled')
<div class="dp-card p-3 mb-3" id="dpStoreNavigationCard">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h6 class="fw-bold mb-0" style="color: #171717;">Store Location &amp; Navigation</h6>
            <div class="small text-muted">
                <strong>{{ $store->name }}</strong>
                @if($storeAddress)
                    &middot; {{ $storeAddress }}
                @endif
                @if($store->postcode)
                    ({{ $store->postcode }})
                @endif
            </div>
        </div>
        <span class="badge rounded-pill bg-light text-dark border">
            {{ match($navMode) { 'internal' => 'Fresh Go Navigation', 'both' => 'Comparison Mode', default => 'Google Maps' } }}
        </span>
    </div>

    @if($navMode === 'external')
        <a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm dp-btn-yellow fw-semibold px-3">
            Navigate with Google Maps &rarr;
        </a>
        <div class="mt-3 rounded-3 overflow-hidden border" style="height: 260px;">
            <iframe title="Store Location Map"
                    width="100%"
                    height="100%"
                    style="border:0;"
                    loading="lazy"
                    referrerpolicy="no-referrer-when-downgrade"
                    src="https://maps.google.com/maps?q={{ urlencode($gmapsDestination) }}&t=&z=15&ie=UTF8&iwloc=&output=embed"></iframe>
        </div>
    @elseif($navMode === 'internal')
        <button type="button" id="dpOpenFreshGoNavBtn" class="btn btn-sm btn-dark fw-semibold px-3 mb-2">
            Open Fresh Go Navigation
        </button>
        <div id="dpFreshGoNavPanel" class="d-none mt-2">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <button type="button" id="dpNavStartBtn" class="btn btn-sm btn-success">Start Navigation</button>
                <button type="button" id="dpNavStopBtn" class="btn btn-sm btn-outline-danger d-none">Stop Navigation</button>
                <button type="button" id="dpNavRecalcBtn" class="btn btn-sm btn-outline-dark">Recalculate Route</button>
                <button type="button" id="dpNavCenterBtn" class="btn btn-sm btn-outline-secondary">Center on My Location</button>
                <button type="button" id="dpNavFullscreenBtn" class="btn btn-sm btn-outline-primary">Full Page</button>
            </div>
            <div id="dpNavStats" class="small text-muted mb-2 d-none">
                Distance: <strong id="dpNavDistance">-</strong> &middot; Est. Driving Time: <strong id="dpNavDuration">-</strong>
            </div>
            <div id="dpNavError" class="alert alert-warning py-2 small d-none"></div>
            <div id="dpFreshGoMap" style="height: 280px; border-radius: 12px; border: 1px solid #E2E8F0;"></div>
        </div>
    @else
        <!-- Both Systems — Comparison Mode -->
        <ul class="nav nav-pills nav-sm gap-2 mb-2" role="tablist">
            <li class="nav-item">
                <button class="nav-link active py-1 px-3 small fw-semibold" id="dpTabFreshGoBtn" data-bs-toggle="pill" data-bs-target="#dpTabFreshGo" type="button">Fresh Go Navigation</button>
            </li>
            <li class="nav-item">
                <button class="nav-link py-1 px-3 small fw-semibold" data-bs-toggle="pill" data-bs-target="#dpTabGoogleMaps" type="button">Google Maps Navigation</button>
            </li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="dpTabFreshGo">
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <button type="button" id="dpNavStartBtn" class="btn btn-sm btn-success">Start Navigation</button>
                    <button type="button" id="dpNavStopBtn" class="btn btn-sm btn-outline-danger d-none">Stop Navigation</button>
                    <button type="button" id="dpNavRecalcBtn" class="btn btn-sm btn-outline-dark">Recalculate Route</button>
                    <button type="button" id="dpNavCenterBtn" class="btn btn-sm btn-outline-secondary">Center on My Location</button>
                <button type="button" id="dpNavFullscreenBtn" class="btn btn-sm btn-outline-primary">Full Page</button>
                </div>
                <div id="dpNavStats" class="small text-muted mb-2 d-none">
                    Fresh Go Route Distance: <strong id="dpNavDistance">-</strong> &middot; Est. Travel Time: <strong id="dpNavDuration">-</strong>
                </div>
                <div id="dpNavError" class="alert alert-warning py-2 small d-none"></div>
                <div id="dpFreshGoMap" style="height: 280px; border-radius: 12px; border: 1px solid #E2E8F0;"></div>
            </div>
            <div class="tab-pane fade" id="dpTabGoogleMaps">
                <p class="small text-muted mb-2">Open turn-by-turn driving directions to <strong>{{ $store->name }}</strong> in Google Maps.</p>
                <a href="{{ $gmapsUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm dp-btn-yellow fw-semibold px-3">
                    Navigate with Google Maps &rarr;
                </a>
                <div class="mt-3 rounded-3 overflow-hidden border" style="height: 260px;">
                    <iframe title="Store Location Map"
                            width="100%"
                            height="100%"
                            style="border:0;"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            src="https://maps.google.com/maps?q={{ urlencode($gmapsDestination) }}&t=&z=15&ie=UTF8&iwloc=&output=embed"></iframe>
                </div>
            </div>
        </div>
    @endif
</div>

@if(in_array($navMode, ['internal', 'both'], true))
@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    .dp-nav-fullscreen {
        position: fixed !important;
        inset: 0 !important;
        z-index: 1080 !important;
        background: #FFFFFF !important;
        padding: 0.75rem !important;
        margin: 0 !important;
        display: flex !important;
        flex-direction: column !important;
    }
    .dp-nav-fullscreen #dpFreshGoMap {
        flex: 1 1 auto !important;
        height: auto !important;
        min-height: 0 !important;
    }
</style>
@endpush
@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const storeLat = {{ $hasCoords ? (float) $store->latitude : 'null' }};
    const storeLng = {{ $hasCoords ? (float) $store->longitude : 'null' }};
    const routeUrl = @json(route('delivery-person.bookings.navigation.route', $booking));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    let map = null, userMarker = null, routeLayer = null, watchId = null, lastPos = null, lastRouteAt = 0;

    function initMap() {
        const mapEl = document.getElementById('dpFreshGoMap');
        if (!mapEl || typeof L === 'undefined') return;
        if (map) { setTimeout(() => map.invalidateSize(), 120); return; }

        const center = (storeLat !== null && storeLng !== null) ? [storeLat, storeLng] : [53.4808, -2.2426];
        map = L.map(mapEl).setView(center, 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        if (storeLat !== null && storeLng !== null) {
            L.marker([storeLat, storeLng]).addTo(map).bindPopup(@json($store->name)).openPopup();
        }
        setTimeout(() => map.invalidateSize(), 150);
    }

    async function fetchRoute(lat, lng) {
        const errEl = document.getElementById('dpNavError');
        errEl?.classList.add('d-none');
        try {
            const res = await fetch(routeUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ origin_lat: lat, origin_lng: lng })
            });
            const data = await res.json();
            if (!res.ok || data.status !== 'ok') throw new Error(data.message || 'Unable to calculate route.');

            const km = (data.distance_meters / 1000).toFixed(2) + ' km';
            const mins = Math.max(1, Math.round(data.duration_seconds / 60)) + ' mins';
            document.getElementById('dpNavDistance').textContent = km;
            document.getElementById('dpNavDuration').textContent = mins;
            document.getElementById('dpNavStats').classList.remove('d-none');

            if (routeLayer && map) map.removeLayer(routeLayer);
            if (data.geometry && map) {
                routeLayer = L.geoJSON(data.geometry, { style: { color: '#3B82F6', weight: 5 } }).addTo(map);
                map.fitBounds(routeLayer.getBounds(), { padding: [24, 24] });
            }
        } catch (ex) {
            if (errEl) {
                errEl.textContent = ex.message || 'Routing failed.';
                errEl.classList.remove('d-none');
            }
        }
    }

    function updatePosition(pos, forceRoute = false) {
        lastPos = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        initMap();
        if (map) {
            if (!userMarker) {
                userMarker = L.circleMarker([lastPos.lat, lastPos.lng], { radius: 7, color: '#16A34A', fillOpacity: 0.9 }).addTo(map).bindPopup('My Location');
            } else {
                userMarker.setLatLng([lastPos.lat, lastPos.lng]);
            }
        }
        const now = Date.now();
        if (forceRoute || (now - lastRouteAt) >= 15000) {
            lastRouteAt = now;
            fetchRoute(lastPos.lat, lastPos.lng);
        }
    }

    function handleGpsError() {
        const errEl = document.getElementById('dpNavError');
        if (errEl) {
            errEl.textContent = 'Location permission denied or unavailable. Current-location routing requires GPS permission.';
            errEl.classList.remove('d-none');
        }
    }

    document.getElementById('dpOpenFreshGoNavBtn')?.addEventListener('click', function () {
        document.getElementById('dpFreshGoNavPanel')?.classList.remove('d-none');
        initMap();
    });

    document.getElementById('dpTabFreshGoBtn')?.addEventListener('shown.bs.tab', initMap);
    @if($navMode === 'both')
        initMap();
    @endif

    document.getElementById('dpNavStartBtn')?.addEventListener('click', function () {
        if (!navigator.geolocation) { handleGpsError(); return; }
        this.classList.add('d-none');
        document.getElementById('dpNavStopBtn')?.classList.remove('d-none');
        navigator.geolocation.getCurrentPosition(updatePosition, handleGpsError, { enableHighAccuracy: true });
        watchId = navigator.geolocation.watchPosition(updatePosition, handleGpsError, { enableHighAccuracy: true });
    });

    document.getElementById('dpNavStopBtn')?.addEventListener('click', function () {
        if (watchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
        }
        this.classList.add('d-none');
        document.getElementById('dpNavStartBtn')?.classList.remove('d-none');
    });

    document.getElementById('dpNavRecalcBtn')?.addEventListener('click', function () {
        if (lastPos) fetchRoute(lastPos.lat, lastPos.lng);
        else if (navigator.geolocation) navigator.geolocation.getCurrentPosition(updatePosition, handleGpsError);
    });

    document.getElementById('dpNavCenterBtn')?.addEventListener('click', function () {
        if (lastPos && map) {
            map.setView([lastPos.lat, lastPos.lng], 15);
        } else if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(function (pos) {
                updatePosition(pos);
                if (map) map.setView([pos.coords.latitude, pos.coords.longitude], 15);
            }, handleGpsError, { enableHighAccuracy: true });
        } else {
            handleGpsError();
        }
    });

    const fsBtn = document.getElementById('dpNavFullscreenBtn');
    const fsContainer = document.getElementById('dpFreshGoNavPanel') || document.getElementById('dpTabFreshGo');
    function toggleFullscreen(forceExit = false) {
        if (!fsContainer || !fsBtn) return;
        const isFs = forceExit ? false : !fsContainer.classList.contains('dp-nav-fullscreen');
        fsContainer.classList.toggle('dp-nav-fullscreen', isFs);
        fsBtn.textContent = isFs ? 'Exit Full Page' : 'Full Page';
        if (map) setTimeout(() => map.invalidateSize(), 120);
    }
    fsBtn?.addEventListener('click', () => toggleFullscreen(false));
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && fsContainer?.classList.contains('dp-nav-fullscreen')) {
            toggleFullscreen(true);
        }
    });
});
</script>
@endpush
@endif
@endif
