<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CustomerWallet;
use App\Models\CustomerWalletTransaction;
use App\Services\CustomerWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Admin\Models\Setting;

class CustomerWalletController extends Controller
{
    public function __construct(
        protected CustomerWalletService $walletService
    ) {}

    public function settings(): View
    {
        $enabled = $this->walletService->isInitialPaymentEnabled();
        $amountMinor = $this->walletService->getConfiguredInitialPaymentMinor();
        $updatedBy = Setting::get(CustomerWalletService::SETTING_UPDATED_BY);
        $updatedAt = Setting::get(CustomerWalletService::SETTING_UPDATED_AT);

        return view('admin::settings.customer-wallet', [
            'enabled' => $enabled,
            'amountMinor' => $amountMinor,
            'amountFormatted' => number_format($amountMinor / 100, 2, '.', ''),
            'currency' => currencyCode(),
            'updatedBy' => $updatedBy,
            'updatedAt' => $updatedAt,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        $enabled = (bool) $validated['enabled'];
        $amountMinor = (int) round(((float) $validated['amount']) * 100);
        $admin = Auth::guard('admin')->user();
        $adminName = $admin?->name ?? 'Admin';
        $now = now()->format('d M Y, H:i');

        Setting::set(CustomerWalletService::SETTING_ENABLED, $enabled ? '1' : '0');
        Setting::set(CustomerWalletService::SETTING_AMOUNT_MINOR, (string) $amountMinor);
        Setting::set(CustomerWalletService::SETTING_UPDATED_BY, $adminName);
        Setting::set(CustomerWalletService::SETTING_UPDATED_AT, $now);

        return response()->json([
            'success' => true,
            'message' => 'Customer Wallet & Initial Payment settings updated.',
            'enabled' => $enabled,
            'amount_minor' => $amountMinor,
            'amount_formatted' => number_format($amountMinor / 100, 2, '.', ''),
            'currency' => currencyCode(),
            'updated_by' => $adminName,
            'updated_at' => $now,
        ]);
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $wallets = CustomerWallet::query()
            ->with('user:id,name,email,phone')
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('total_minor')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $totals = CustomerWallet::query()
            ->selectRaw('COALESCE(SUM(available_minor), 0) as available_sum, COALESCE(SUM(reserved_minor), 0) as reserved_sum, COALESCE(SUM(total_minor), 0) as total_sum')
            ->first();

        $cancelledReservedSum = (int) Booking::query()
            ->where('booking_status', Booking::STATUS_CANCELLED)
            ->where('wallet_allocated_minor', '>', 0)
            ->sum('wallet_allocated_minor');

        return view('admin::customer-wallets.index', [
            'wallets' => $wallets,
            'search' => $search,
            'totals' => $totals,
            'cancelledReservedSum' => $cancelledReservedSum,
            'currency' => currencyCode(),
        ]);
    }

    public function show(CustomerWallet $wallet): View
    {
        $wallet->load('user:id,name,email,phone');
        $transactions = CustomerWalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->with('booking:id,reference')
            ->latest('id')
            ->paginate(25);

        return view('admin::customer-wallets.show', [
            'wallet' => $wallet,
            'transactions' => $transactions,
            'currency' => $wallet->currency ?: currencyCode(),
        ]);
    }

    public function adjust(Request $request, CustomerWallet $wallet): JsonResponse
    {
        $validated = $request->validate([
            'direction' => ['required', 'in:credit,debit'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $amountMinor = (int) round(((float) $validated['amount']) * 100);
        $deltaMinor = $validated['direction'] === 'credit' ? $amountMinor : -$amountMinor;
        $adminId = (int) (Auth::guard('admin')->id() ?? 0);

        try {
            $tx = $this->walletService->adminAdjustWallet(
                $wallet->user_id,
                $deltaMinor,
                $adminId,
                $validated['notes']
            );

            $wallet->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Wallet balance adjusted successfully.',
                'transaction_id' => $tx->id,
                'available_minor' => $wallet->available_minor,
                'reserved_minor' => $wallet->reserved_minor,
                'total_minor' => $wallet->total_minor,
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function bookingInitialPayments(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $bookingStatus = trim((string) $request->query('booking_status', ''));
        $reservationStatus = trim((string) $request->query('reservation_status', ''));
        $paymentMethod = trim((string) $request->query('payment_method', ''));

        $query = Booking::query()
            ->with(['user:id,name,email', 'user.wallet'])
            ->where(function ($q) {
                $q->where('initial_payment_required_minor', '>', 0)
                    ->orWhere('initial_payment_paid_minor', '>', 0)
                    ->orWhere('wallet_allocated_minor', '>', 0);
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('reference', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_email', 'like', "%{$search}%");
                });
            })
            ->when($bookingStatus !== '', fn ($q) => $q->where('booking_status', $bookingStatus))
            ->when($paymentMethod !== '', fn ($q) => $q->where('initial_payment_gateway', $paymentMethod));

        if ($reservationStatus === 'cancelled_with_reserved') {
            $query->where('booking_status', Booking::STATUS_CANCELLED)
                ->where('wallet_allocated_minor', '>', 0);
        } elseif ($reservationStatus === 'reserved') {
            $query->where('wallet_allocated_minor', '>', 0);
        } elseif ($reservationStatus === 'released') {
            $query->where('initial_payment_status', 'refunded');
        } elseif ($reservationStatus === 'pending') {
            $query->where('initial_payment_status', 'pending');
        }

        $paginator = $query->latest('id')->paginate(15);

        $items = collect($paginator->items())->map(function (Booking $b) {
            $wallet = $b->user?->wallet;
            $reservedForBooking = (int) ($b->wallet_allocated_minor ?? 0);
            $isCancelled = $b->booking_status === Booking::STATUS_CANCELLED;
            $eligible = $isCancelled
                && $reservedForBooking > 0
                && $b->initial_payment_status !== 'refunded'
                && $wallet
                && (int) $wallet->reserved_minor >= $reservedForBooking;

            $resLabel = match (true) {
                $eligible => 'Eligible for Release',
                $b->initial_payment_status === 'refunded' => 'Released',
                $reservedForBooking > 0 => 'Reserved',
                $b->initial_payment_status === 'pending' => 'Pending Payment',
                default => ucfirst((string) $b->initial_payment_status),
            };

            return [
                'id' => $b->id,
                'reference' => $b->reference,
                'customer_name' => $b->customer_name ?: ($b->user?->name ?? 'Guest'),
                'customer_email' => $b->customer_email ?: ($b->user?->email ?? ''),
                'booking_status' => $b->booking_status,
                'currency' => $b->currency ?: currencyCode(),
                'initial_payment_formatted' => number_format(((int) $b->initial_payment_paid_minor) / 100, 2),
                'reserved_formatted' => number_format($reservedForBooking / 100, 2),
                'eligible_release_minor' => $eligible ? $reservedForBooking : 0,
                'eligible_release_formatted' => number_format(($eligible ? $reservedForBooking : 0) / 100, 2),
                'reservation_status' => $resLabel,
                'eligible_for_release' => $eligible,
                'payment_method' => $b->initial_payment_gateway ? ucfirst($b->initial_payment_gateway) : ucfirst((string) $b->payment_gateway),
                'booking_url' => route('admin.bookings.show', $b->id),
                'wallet_id' => $wallet?->id,
                'ledger_url' => $wallet ? route('admin.customer-wallets.show', $wallet->id) : null,
            ];
        })->values();

        $totals = CustomerWallet::query()
            ->selectRaw('COALESCE(SUM(available_minor), 0) as available_sum, COALESCE(SUM(reserved_minor), 0) as reserved_sum, COALESCE(SUM(total_minor), 0) as total_sum')
            ->first();

        $cancelledReservedSum = (int) Booking::query()
            ->where('booking_status', Booking::STATUS_CANCELLED)
            ->where('wallet_allocated_minor', '>', 0)
            ->sum('wallet_allocated_minor');

        return response()->json([
            'success' => true,
            'bookings' => $items,
            'totals' => [
                'currency' => currencyCode(),
                'total_formatted' => number_format(($totals->total_sum ?? 0) / 100, 2),
                'reserved_formatted' => number_format(($totals->reserved_sum ?? 0) / 100, 2),
                'available_formatted' => number_format(($totals->available_sum ?? 0) / 100, 2),
                'cancelled_reserved_formatted' => number_format($cancelledReservedSum / 100, 2),
            ],
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function releasePreview(Booking $booking): JsonResponse
    {
        $wallet = $booking->user_id ? CustomerWallet::where('user_id', $booking->user_id)->first() : null;
        $reservedForBooking = (int) ($booking->wallet_allocated_minor ?? 0);
        $eligible = $booking->booking_status === Booking::STATUS_CANCELLED
            && $reservedForBooking > 0
            && $booking->initial_payment_status !== 'refunded'
            && $wallet
            && (int) $wallet->reserved_minor >= $reservedForBooking;

        if (! $eligible) {
            return response()->json([
                'success' => false,
                'message' => 'This booking is not eligible for reserved wallet release.',
            ], 422);
        }

        $curr = $wallet->currency ?: ($booking->currency ?: currencyCode());
        $availBefore = (int) $wallet->available_minor;
        $resBefore = (int) $wallet->reserved_minor;

        return response()->json([
            'success' => true,
            'booking_id' => $booking->id,
            'reference' => $booking->reference,
            'customer_name' => $booking->customer_name ?: ($booking->user?->name ?? 'Customer'),
            'booking_status' => ucfirst($booking->booking_status),
            'currency' => $curr,
            'initial_payment_formatted' => number_format(((int) $booking->initial_payment_paid_minor) / 100, 2),
            'release_formatted' => number_format($reservedForBooking / 100, 2),
            'available_before_formatted' => number_format($availBefore / 100, 2),
            'reserved_before_formatted' => number_format($resBefore / 100, 2),
            'available_after_formatted' => number_format(($availBefore + $reservedForBooking) / 100, 2),
            'reserved_after_formatted' => number_format(($resBefore - $reservedForBooking) / 100, 2),
        ]);
    }

    public function releaseToAvailable(Request $request, Booking $booking): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($booking->booking_status !== Booking::STATUS_CANCELLED || (int) $booking->wallet_allocated_minor <= 0 || $booking->initial_payment_status === 'refunded') {
            return response()->json([
                'success' => false,
                'message' => 'Booking is not eligible for reserved wallet release.',
            ], 422);
        }

        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';
        $tx = $this->walletService->releaseBookingReservation(
            $booking,
            "Admin release ({$adminName}): " . $validated['reason']
        );

        if (! $tx) {
            return response()->json([
                'success' => false,
                'message' => 'No reserved funds available to release.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Released {$tx->currency} " . number_format($tx->amount_minor / 100, 2) . " to Available Balance.",
            'transaction_id' => $tx->id,
        ]);
    }

    public function walletDetails(Request $request, CustomerWallet $wallet): JsonResponse
    {
        $wallet->load('user:id,name,email');
        $filter = trim((string) $request->query('filter', 'cancelled_reserved'));
        $curr = $wallet->currency ?: currencyCode();

        $query = Booking::query()
            ->where('user_id', $wallet->user_id)
            ->where(function ($q) {
                $q->where('initial_payment_required_minor', '>', 0)
                    ->orWhere('initial_payment_paid_minor', '>', 0)
                    ->orWhere('wallet_allocated_minor', '>', 0);
            });

        if ($filter === 'cancelled_reserved') {
            $query->where('booking_status', Booking::STATUS_CANCELLED)
                ->where('wallet_allocated_minor', '>', 0);
        } elseif ($filter === 'cancelled') {
            $query->where('booking_status', Booking::STATUS_CANCELLED);
        }

        $bookings = $query->latest('id')->limit(50)->get()->map(function (Booking $b) use ($wallet, $curr) {
            $reservedForBooking = (int) ($b->wallet_allocated_minor ?? 0);
            $eligible = $b->booking_status === Booking::STATUS_CANCELLED
                && $reservedForBooking > 0
                && $b->initial_payment_status !== 'refunded'
                && (int) $wallet->reserved_minor >= $reservedForBooking;

            $resLabel = match (true) {
                $eligible => 'Eligible for Release',
                $b->initial_payment_status === 'refunded' => 'Released',
                $reservedForBooking > 0 => 'Reserved',
                $b->initial_payment_status === 'pending' => 'Pending Payment',
                default => ucfirst((string) $b->initial_payment_status),
            };

            $availBefore = (int) $wallet->available_minor;
            $resBefore = (int) $wallet->reserved_minor;

            return [
                'id' => $b->id,
                'reference' => $b->reference,
                'booking_status' => $b->booking_status,
                'currency' => $b->currency ?: $curr,
                'initial_payment_formatted' => number_format(((int) $b->initial_payment_paid_minor) / 100, 2),
                'reserved_formatted' => number_format($reservedForBooking / 100, 2),
                'eligible_release_formatted' => number_format(($eligible ? $reservedForBooking : 0) / 100, 2),
                'reservation_status' => $resLabel,
                'eligible_for_release' => $eligible,
                'booking_url' => route('admin.bookings.show', $b->id),
                'available_before_formatted' => number_format($availBefore / 100, 2),
                'reserved_before_formatted' => number_format($resBefore / 100, 2),
                'available_after_formatted' => number_format(($availBefore + $reservedForBooking) / 100, 2),
                'reserved_after_formatted' => number_format(($resBefore - $reservedForBooking) / 100, 2),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'customer' => [
                'id' => $wallet->user_id,
                'name' => $wallet->user?->name ?? 'Customer #' . $wallet->user_id,
                'email' => $wallet->user?->email ?? '',
            ],
            'wallet' => [
                'id' => $wallet->id,
                'currency' => $curr,
                'available_formatted' => number_format($wallet->available_minor / 100, 2),
                'reserved_formatted' => number_format($wallet->reserved_minor / 100, 2),
                'total_formatted' => number_format($wallet->total_minor / 100, 2),
                'ledger_url' => route('admin.customer-wallets.show', $wallet->id),
            ],
            'bookings' => $bookings,
        ]);
    }

    public function pickupPhotoView(Booking $booking, \App\Models\BookingPickupPhoto $photo)
    {
        if ((int) $photo->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $disk = \Illuminate\Support\Facades\Storage::disk($photo->disk ?: 'local');
        if (! $disk->exists($photo->path)) {
            abort(404);
        }

        return response()->file($disk->path($photo->path), [
            'Content-Type' => $photo->mime_type ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
