@extends('admin::layouts.app')

@section('title', 'Customer Wallet Ledger')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1">{{ $wallet->user?->name ?? 'Customer #' . $wallet->user_id }} — Wallet Ledger</h4>
            <p class="text-muted mb-0 small">{{ $wallet->user?->email }}</p>
        </div>
        <a href="{{ route('admin.customer-wallets.index') }}" class="btn btn-outline-secondary btn-sm">Back to Wallets</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">Available Balance</div>
                <div class="fs-4 fw-bold text-success">{{ $currency }} {{ number_format($wallet->available_minor / 100, 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">Reserved for Bookings</div>
                <div class="fs-4 fw-bold text-warning">{{ $currency }} {{ number_format($wallet->reserved_minor / 100, 2) }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">Total Wallet Funds</div>
                <div class="fs-4 fw-bold">{{ $currency }} {{ number_format($wallet->total_minor / 100, 2) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Transaction History</h6>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Direction</th>
                            <th>Booking</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end">Available After</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $tx)
                            <tr>
                                <td class="small">{{ $tx->created_at?->format('d M Y H:i') }}</td>
                                <td><span class="badge bg-light text-dark">{{ $tx->type }}</span></td>
                                <td>{{ ucfirst($tx->direction) }}</td>
                                <td>{{ $tx->booking?->reference ?? '—' }}</td>
                                <td class="text-end fw-semibold">{{ $tx->currency }} {{ number_format($tx->amount_minor / 100, 2) }}</td>
                                <td class="text-end">{{ $tx->currency }} {{ number_format($tx->balance_available_after_minor / 100, 2) }}</td>
                                <td class="small text-muted">{{ $tx->notes }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No transactions recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $transactions->links() }}</div>
        </div>
    </div>
</div>
@endsection
