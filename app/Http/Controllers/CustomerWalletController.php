<?php

namespace App\Http\Controllers;

use App\Models\CustomerWallet;
use App\Models\CustomerWalletTransaction;
use App\Services\CustomerWalletService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerWalletController extends Controller
{
    public function __construct(
        protected CustomerWalletService $walletService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $wallet = $this->walletService->getOrCreateWallet($user->id, currencyCode());
        $currency = $wallet->currency ?: currencyCode();

        $overview = $this->buildOverview($wallet);

        return view('customer.wallet', [
            'wallet' => $wallet,
            'currency' => $currency,
            'overview' => $overview,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->walletService->getOrCreateWallet($user->id, currencyCode());
        $currency = $wallet->currency ?: currencyCode();

        $type = trim((string) $request->query('type', ''));
        $search = trim((string) $request->query('search', ''));
        $dateRange = trim((string) $request->query('date_range', 'all'));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $perPage = min(25, max(5, (int) $request->query('per_page', 10)));

        $tz = config('app.timezone', 'Europe/London');

        $query = CustomerWalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('user_id', $user->id)
            ->with('booking:id,reference')
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhere('external_reference', 'like', "%{$search}%")
                        ->orWhereHas('booking', fn ($bq) => $bq->where('reference', 'like', "%{$search}%"));
                });
            });

        if ($dateRange === '7d') {
            $query->where('created_at', '>=', Carbon::now($tz)->subDays(7)->startOfDay()->utc());
        } elseif ($dateRange === '30d') {
            $query->where('created_at', '>=', Carbon::now($tz)->subDays(30)->startOfDay()->utc());
        } elseif ($dateRange === 'custom') {
            if ($dateFrom !== '') {
                $query->where('created_at', '>=', Carbon::parse($dateFrom, $tz)->startOfDay()->utc());
            }
            if ($dateTo !== '') {
                $query->where('created_at', '<=', Carbon::parse($dateTo, $tz)->endOfDay()->utc());
            }
        }

        $paginator = $query->latest('id')->paginate($perPage);

        $items = collect($paginator->items())->map(fn (CustomerWalletTransaction $tx) => $this->formatTransaction($tx))->values();

        return response()->json([
            'success' => true,
            'wallet' => [
                'currency' => $currency,
                'available_minor' => (int) $wallet->available_minor,
                'reserved_minor' => (int) $wallet->reserved_minor,
                'total_minor' => (int) $wallet->total_minor,
                'available_formatted' => number_format($wallet->available_minor / 100, 2),
                'reserved_formatted' => number_format($wallet->reserved_minor / 100, 2),
                'total_formatted' => number_format($wallet->total_minor / 100, 2),
            ],
            'overview' => $this->buildOverview($wallet),
            'transactions' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
        ]);
    }

    public function showTransaction(Request $request, CustomerWalletTransaction $transaction): JsonResponse
    {
        if ((int) $transaction->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized access to wallet transaction.');
        }

        $transaction->load('booking:id,reference');

        return response()->json([
            'success' => true,
            'transaction' => $this->formatTransaction($transaction, true),
        ]);
    }

    protected function buildOverview(CustomerWallet $wallet): array
    {
        $base = CustomerWalletTransaction::query()->where('wallet_id', $wallet->id);

        $totalTransactions = (clone $base)->count();
        $verifiedInitialPayments = (clone $base)
            ->where('type', CustomerWalletTransaction::TYPE_INITIAL_PAYMENT_CREDIT)
            ->where('status', CustomerWalletTransaction::STATUS_COMPLETED)
            ->count();
        $activeReservations = (clone $base)
            ->where('type', CustomerWalletTransaction::TYPE_BOOKING_RESERVATION)
            ->whereHas('booking', fn ($q) => $q->where('wallet_allocated_minor', '>', 0))
            ->count();
        $lastTx = (clone $base)->latest('id')->first();

        return [
            'total_transactions' => $totalTransactions,
            'active_reservations' => $activeReservations,
            'verified_initial_payments' => $verifiedInitialPayments,
            'last_activity' => $lastTx?->created_at?->format('d M Y, H:i') ?? 'No activity yet',
        ];
    }

    protected function formatTransaction(CustomerWalletTransaction $tx, bool $detailed = false): array
    {
        $typeLabels = [
            CustomerWalletTransaction::TYPE_INITIAL_PAYMENT_CREDIT => 'Initial Payment',
            CustomerWalletTransaction::TYPE_BOOKING_RESERVATION => 'Booking Reservation',
            CustomerWalletTransaction::TYPE_BOOKING_ALLOCATION => 'Booking Allocation',
            CustomerWalletTransaction::TYPE_RESERVATION_RELEASE => 'Reservation Release',
            CustomerWalletTransaction::TYPE_REFUND_CREDIT => 'Refund Credit',
            CustomerWalletTransaction::TYPE_ADMIN_ADJUSTMENT => 'Wallet Adjustment',
            CustomerWalletTransaction::TYPE_WALLET_DEBIT => 'Wallet Debit',
        ];

        $directionLabels = [
            CustomerWalletTransaction::DIRECTION_CREDIT => 'Credit',
            CustomerWalletTransaction::DIRECTION_DEBIT => 'Debit',
            CustomerWalletTransaction::DIRECTION_RESERVE => 'Reserved',
            CustomerWalletTransaction::DIRECTION_RELEASE => 'Released',
        ];

        $data = [
            'id' => $tx->id,
            'reference' => 'WTX-' . str_pad((string) $tx->id, 6, '0', STR_PAD_LEFT),
            'type' => $tx->type,
            'type_label' => $typeLabels[$tx->type] ?? ucfirst(str_replace('_', ' ', $tx->type)),
            'direction' => $tx->direction,
            'direction_label' => $directionLabels[$tx->direction] ?? ucfirst($tx->direction),
            'status' => $tx->status,
            'status_label' => ucfirst($tx->status),
            'amount_minor' => (int) $tx->amount_minor,
            'amount_formatted' => number_format($tx->amount_minor / 100, 2),
            'currency' => $tx->currency ?: currencyCode(),
            'booking_reference' => $tx->booking?->reference,
            'created_at_formatted' => $tx->created_at?->format('d M Y, H:i') ?? '—',
            'notes' => $tx->type === CustomerWalletTransaction::TYPE_ADMIN_ADJUSTMENT
                ? 'Authorized wallet balance adjustment'
                : ($tx->notes ?: '—'),
        ];

        if ($detailed) {
            $data['payment_gateway'] = $tx->payment_gateway ? ucfirst($tx->payment_gateway) : null;
            $data['balance_available_after'] = $tx->currency . ' ' . number_format($tx->balance_available_after_minor / 100, 2);
            $data['balance_reserved_after'] = $tx->currency . ' ' . number_format($tx->balance_reserved_after_minor / 100, 2);
        }

        return $data;
    }
}
