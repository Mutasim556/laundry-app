@extends('admin::layouts.app')

@section('title', 'Delivery & No-Show Incidents')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1">Delivery &amp; No-Show Incidents</h4>
            <p class="text-muted mb-0 small">Review reported Delivery Person failures and Customer no-show incidents.</p>
        </div>
        <a href="{{ route('admin.settings.delivery-no-show-fines') }}" class="btn btn-outline-dark btn-sm rounded-pill px-3 fw-semibold">Fine Settings</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Incident</th>
                            <th>Booking</th>
                            <th>Party</th>
                            <th>Fine Type</th>
                            <th class="text-end">Assessed</th>
                            <th class="text-end">Collected</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($incidents as $inc)
                            <tr>
                                <td class="fw-semibold">{{ $inc->incident_reference }}</td>
                                <td>{{ $inc->booking?->reference ?? '—' }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $inc->responsible_party)) }}</td>
                                <td class="small">{{ str_replace('_', ' ', $inc->fine_type) }}</td>
                                <td class="text-end">{{ $inc->currency }} {{ number_format($inc->assessed_minor / 100, 2) }}</td>
                                <td class="text-end fw-semibold text-success">{{ $inc->currency }} {{ number_format($inc->collected_minor / 100, 2) }}</td>
                                <td><span class="badge bg-light text-dark border">{{ ucfirst($inc->status) }}</span></td>
                                <td class="text-end">
                                    @if(in_array($inc->status, ['reported', 'under_review'], true))
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-success btn-sm" onclick="handleIncidentAction('approve', {{ $inc->id }})">Approve</button>
                                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="handleIncidentAction('reject', {{ $inc->id }})">Reject</button>
                                        </div>
                                    @else
                                        <span class="small text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No delivery or no-show incidents recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $incidents->links() }}</div>
        </div>
    </div>
</div>
<script>
async function handleIncidentAction(action, id) {
    const notes = action === 'reject' ? prompt('Enter rejection reason (required):') : prompt('Optional admin notes:');
    if (action === 'reject' && (!notes || notes.trim().length < 3)) return;
    const res = await fetch(`/admin/delivery-no-show-incidents/${id}/${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ admin_notes: notes || '', authorize_wallet_debit: true })
    });
    const d = await res.json();
    alert(d.message || 'Done');
    if (d.success) window.location.reload();
}
</script>
@endsection
