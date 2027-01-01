<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingCustomerPayment;
use App\Models\DeliveryAssignment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Models\Store;

class MyIncomeReportService
{
    public const TYPE_IN_HOUSE = 'in_house';
    public const TYPE_VENDOR = 'vendor';
    public const TYPE_UNCLASSIFIED = 'unclassified';

    public function getReport(array $filters = []): array
    {
        $period = $this->resolvePeriod($filters);
        $start = $period['start'];
        $end = $period['end'];
        $currency = strtoupper((string) ($filters['currency'] ?? 'GBP'));
        $storeTypeFilter = (string) ($filters['store_type'] ?? 'all');
        $storeIdFilter = ! empty($filters['store_id']) ? (int) $filters['store_id'] : null;
        $search = trim((string) ($filters['search'] ?? ''));
        $basis = in_array(($filters['basis'] ?? 'earned'), ['earned', 'cash'], true) ? $filters['basis'] : 'earned';

        $bookings = Booking::query()
            ->with(['assignedStore:id,name,store_code,ownership_type,store_type,vendor_id'])
            ->where('currency', $currency)
            ->whereBetween('created_at', [$start, $end])
            ->when($storeIdFilter, fn ($q) => $q->where('assigned_store_id', $storeIdFilter))
            ->get();

        $bookingIds = $bookings->pluck('id')->all();

        // Aggregate verified customer payments per booking (prevents 1-to-many join duplication)
        $paymentsByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('booking_customer_payments')) {
            $hasGatewayFee = Schema::hasColumn('booking_customer_payments', 'stripe_fee_minor');
            $paymentsByBooking = DB::table('booking_customer_payments')
                ->whereIn('booking_id', $bookingIds)
                ->where('currency', $currency)
                ->whereIn('status', ['verified', 'confirmed', 'paid', 'succeeded', 'completed'])
                ->selectRaw('booking_id, SUM(amount_minor) as paid_minor, ' . ($hasGatewayFee ? 'SUM(COALESCE(stripe_fee_minor, 0))' : '0') . ' as fee_minor')
                ->groupBy('booking_id')
                ->get()
                ->keyBy('booking_id');
        }

        // Aggregate Delivery Person job costs per booking (Collection + Final Delivery)
        $dpCostsByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('delivery_assignments')) {
            $hasEarningCol = Schema::hasColumn('delivery_assignments', 'earning_amount_minor');
            if ($hasEarningCol) {
                $dpCostsByBooking = DB::table('delivery_assignments')
                    ->whereIn('booking_id', $bookingIds)
                    ->whereIn('status', ['completed', 'handed_over', 'delivered'])
                    ->selectRaw('booking_id, SUM(COALESCE(earning_amount_minor, 0)) as dp_cost_minor')
                    ->groupBy('booking_id')
                    ->get()
                    ->keyBy('booking_id');
            }
        }

        // Aggregate Vendor Store Share per booking from authoritative booking_store_earnings
        $storeShareByBooking = collect();
        if (! empty($bookingIds) && Schema::hasTable('booking_store_earnings')) {
            $storeShareByBooking = DB::table('booking_store_earnings')
                ->whereIn('booking_id', $bookingIds)
                ->selectRaw('booking_id, SUM(COALESCE(net_store_earnings_minor, 0)) as store_share_minor')
                ->groupBy('booking_id')
                ->get()
                ->keyBy('booking_id');
        }

        $buckets = [
            self::TYPE_IN_HOUSE => $this->emptyBucket('In-House Stores'),
            self::TYPE_VENDOR => $this->emptyBucket('Vendor Stores'),
            self::TYPE_UNCLASSIFIED => $this->emptyBucket('Unclassified Legacy Stores'),
        ];
        $storeRows = [];
        $bookingRows = [];

        foreach ($bookings as $booking) {
            /** @var Store|null $store */
            $store = $booking->assignedStore;
            $type = $this->resolveStoreType($booking, $store);

            if ($storeTypeFilter !== 'all' && $type !== $storeTypeFilter) {
                continue;
            }

            $pay = $paymentsByBooking->get($booking->id);
            $dp = $dpCostsByBooking->get($booking->id);

            $grossMinor = (int) ($booking->final_amount_minor ?? $booking->estimated_amount_minor ?? 0);
            $paidMinor = (int) ($pay->paid_minor ?? 0);
            $feeMinor = (int) ($pay->fee_minor ?? 0);
            $refundMinor = (int) ($booking->refunded_amount_minor ?? 0);
            $dpCostMinor = (int) ($dp->dp_cost_minor ?? 0);

            // Vendor Store Share ONLY applies to Vendor Stores, never In-House Stores
            $storeShareMinor = $type === self::TYPE_VENDOR
                ? (int) ($storeShareByBooking->get($booking->id)?->store_share_minor ?? 0)
                : 0;

            $isCancelled = $booking->booking_status === Booking::STATUS_CANCELLED;
            $fineCollectedForBooking = 0;
            if ($isCancelled) {
                $cancelReq = $booking->cancellationRequests()
                    ->whereIn('status', ['approved', 'completed'])
                    ->latest('id')
                    ->first();
                if ($cancelReq) {
                    $fineCollectedForBooking = max(0, (int) $cancelReq->fine_applied_minor - (int) $cancelReq->unpaid_fine_minor);
                }
                $opFineCollected = (int) \App\Models\OperationalFineIncident::where('booking_id', $booking->id)
                    ->whereIn('status', [\App\Models\OperationalFineIncident::STATUS_APPROVED, \App\Models\OperationalFineIncident::STATUS_APPLIED])
                    ->sum('collected_minor');
                $fineCollectedForBooking += $opFineCollected;
                $recognizedMinor = $fineCollectedForBooking;
            } else {
                $recognizedMinor = $basis === 'cash' ? $paidMinor : $grossMinor;
            }
            $contributionMinor = $recognizedMinor - $storeShareMinor - $refundMinor - $dpCostMinor - $feeMinor;

            $buckets[$type]['bookings']++;
            $buckets[$type]['gross_revenue_minor'] += $grossMinor;
            $buckets[$type]['verified_receipts_minor'] += $paidMinor;
            $buckets[$type]['recognized_revenue_minor'] += $recognizedMinor;
            $buckets[$type]['store_share_minor'] += $storeShareMinor;
            $buckets[$type]['dp_cost_minor'] += $dpCostMinor;
            $buckets[$type]['gateway_fee_minor'] += $feeMinor;
            $buckets[$type]['refund_minor'] += $refundMinor;
            $buckets[$type]['contribution_minor'] += $contributionMinor;

            $sid = (int) ($store?->id ?? 0);
            $sName = $store?->name ?? 'Unassigned Store';
            if ($search !== '' && ! str_contains(mb_strtolower($sName), mb_strtolower($search))) {
                continue;
            }

            if (! isset($storeRows[$sid])) {
                $storeRows[$sid] = [
                    'store_id' => $sid,
                    'store_name' => $sName,
                    'store_code' => $store?->store_code ?? '—',
                    'store_type' => $type,
                    'store_type_label' => $this->typeLabel($type),
                    'bookings' => 0,
                    'revenue_minor' => 0,
                    'store_share_minor' => 0,
                    'dp_cost_minor' => 0,
                    'gateway_fee_minor' => 0,
                    'contribution_minor' => 0,
                ];
            }
            $storeRows[$sid]['bookings']++;
            $storeRows[$sid]['revenue_minor'] += $recognizedMinor;
            $storeRows[$sid]['store_share_minor'] += $storeShareMinor;
            $storeRows[$sid]['dp_cost_minor'] += $dpCostMinor;
            $storeRows[$sid]['gateway_fee_minor'] += $feeMinor;
            $storeRows[$sid]['contribution_minor'] += $contributionMinor;

            $bookingRows[] = [
                'id' => $booking->id,
                'reference' => $booking->booking_reference ?? ('#' . $booking->id),
                'store_name' => $sName,
                'store_type_label' => $this->typeLabel($type),
                'date' => optional($booking->created_at)->format('d M Y'),
                'revenue_minor' => $recognizedMinor,
                'store_share_minor' => $storeShareMinor,
                'dp_cost_minor' => $dpCostMinor,
                'gateway_fee_minor' => $feeMinor,
                'refund_minor' => $refundMinor,
                'contribution_minor' => $contributionMinor,
                'currency' => $currency,
            ];
        }

        foreach ($buckets as $k => &$b) {
            $b['margin_pct'] = $b['recognized_revenue_minor'] > 0
                ? round(($b['contribution_minor'] / $b['recognized_revenue_minor']) * 100, 1)
                : null;
        }
        unset($b);

        $storeList = collect($storeRows)->map(function ($r) use ($currency) {
            $r['margin_pct'] = $r['revenue_minor'] > 0
                ? round(($r['contribution_minor'] / $r['revenue_minor']) * 100, 1)
                : null;
            $r['revenue_formatted'] = $this->fmt($r['revenue_minor'], $currency);
            $r['store_share_formatted'] = $this->fmt($r['store_share_minor'], $currency);
            $r['dp_cost_formatted'] = $this->fmt($r['dp_cost_minor'], $currency);
            $r['gateway_fee_formatted'] = $this->fmt($r['gateway_fee_minor'], $currency);
            $r['contribution_formatted'] = $this->fmt($r['contribution_minor'], $currency);

            return $r;
        })->sortByDesc('contribution_minor')->values()->all();

        $totalRecognized = $buckets[self::TYPE_IN_HOUSE]['recognized_revenue_minor']
            + $buckets[self::TYPE_VENDOR]['recognized_revenue_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['recognized_revenue_minor'];
        $totalReceipts = $buckets[self::TYPE_IN_HOUSE]['verified_receipts_minor']
            + $buckets[self::TYPE_VENDOR]['verified_receipts_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['verified_receipts_minor'];
        $outstandingMinor = max(0, $totalRecognized - $totalReceipts);
        $totalVendorShare = $buckets[self::TYPE_VENDOR]['store_share_minor'];
        $totalDpCosts = $buckets[self::TYPE_IN_HOUSE]['dp_cost_minor']
            + $buckets[self::TYPE_VENDOR]['dp_cost_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['dp_cost_minor'];
        $totalFees = $buckets[self::TYPE_IN_HOUSE]['gateway_fee_minor']
            + $buckets[self::TYPE_VENDOR]['gateway_fee_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['gateway_fee_minor'];
        $netContribution = $buckets[self::TYPE_IN_HOUSE]['contribution_minor']
            + $buckets[self::TYPE_VENDOR]['contribution_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['contribution_minor'];

        $bookingSummary = $this->buildBookingSummary($bookings, $currency);
        $paymentsSummary = $this->buildPaymentsSummary($bookingIds, $currency, $bookings);
        $deliveryPersonSummary = $this->buildDeliveryPersonSummary($bookingIds, $start, $end, $currency);
        $storePayoutsSummary = $this->buildStorePayoutsSummary($totalVendorShare, $start, $end, $currency);
        $trend = $this->buildTrend($bookings, $period);
        $reconciliation = $this->buildReconciliation($buckets, $storeList, $netContribution, $paymentsSummary, $search);

        $totalDiscountsApplied = (int) $bookings->sum('discount_minor');
        $grossSalesBeforeDiscounts = $totalRecognized + $totalDiscountsApplied;

        return [
            'period' => [
                'type' => $period['type'],
                'label' => $period['label'],
                'date' => $period['date'],
                'month' => $period['month'],
                'year' => $period['year'],
                'prev_value' => $period['prev_value'],
                'next_value' => $period['next_value'],
                'current_value' => $period['current_value'],
                'month_label' => $period['label'],
                'prev_month' => $period['prev_value'],
                'next_month' => $period['next_value'],
                'current_month' => $period['current_value'],
            ],
            'currency' => $currency,
            'basis' => $basis,
            'summary' => [
                'total_recognized_revenue_minor' => $totalRecognized,
                'total_recognized_revenue_formatted' => $this->fmt($totalRecognized, $currency),
                'gross_sales_before_discounts_minor' => $grossSalesBeforeDiscounts,
                'gross_sales_before_discounts_formatted' => $this->fmt($grossSalesBeforeDiscounts, $currency),
                'discounts_applied_minor' => $totalDiscountsApplied,
                'discounts_applied_formatted' => $this->fmt($totalDiscountsApplied, $currency),
                'net_sales_after_discounts_minor' => $totalRecognized,
                'net_sales_after_discounts_formatted' => $this->fmt($totalRecognized, $currency),
                'total_receipts_minor' => $totalReceipts,
                'total_receipts_formatted' => $this->fmt($totalReceipts, $currency),
                'outstanding_receivables_minor' => $outstandingMinor,
                'outstanding_receivables_formatted' => $this->fmt($outstandingMinor, $currency),
                'in_house_income_minor' => $buckets[self::TYPE_IN_HOUSE]['contribution_minor'],
                'in_house_income_formatted' => $this->fmt($buckets[self::TYPE_IN_HOUSE]['contribution_minor'], $currency),
                'vendor_income_minor' => $buckets[self::TYPE_VENDOR]['contribution_minor'],
                'vendor_income_formatted' => $this->fmt($buckets[self::TYPE_VENDOR]['contribution_minor'], $currency),
                'unclassified_income_minor' => $buckets[self::TYPE_UNCLASSIFIED]['contribution_minor'],
                'unclassified_income_formatted' => $this->fmt($buckets[self::TYPE_UNCLASSIFIED]['contribution_minor'], $currency),
                'vendor_share_minor' => $totalVendorShare,
                'vendor_share_formatted' => $this->fmt($totalVendorShare, $currency),
                'dp_costs_minor' => $totalDpCosts,
                'dp_costs_formatted' => $this->fmt($totalDpCosts, $currency),
                'gateway_fees_minor' => $totalFees,
                'gateway_fees_formatted' => $this->fmt($totalFees, $currency),
                'net_business_income_minor' => $netContribution,
                'net_business_income_formatted' => $this->fmt($netContribution, $currency),
                'other_expenses_note' => 'Not tracked (operating costs such as rent/salaries/supplies are not recorded)',
            ],
            'in_house' => $this->formatBucket($buckets[self::TYPE_IN_HOUSE], $currency),
            'vendor' => $this->formatBucket($buckets[self::TYPE_VENDOR], $currency),
            'unclassified' => $this->formatBucket($buckets[self::TYPE_UNCLASSIFIED], $currency),
            'stores' => $storeList,
            'bookings' => array_slice($bookingRows, 0, 100),
            'booking_summary' => $bookingSummary,
            'payments_summary' => $paymentsSummary,
            'delivery_person_summary' => $deliveryPersonSummary,
            'store_payouts_summary' => $storePayoutsSummary,
            'trend' => $trend,
            'reconciliation' => $reconciliation,
            'charts' => [
                'comparison' => [
                    'labels' => ['In-House Stores', 'Vendor Stores'],
                    'revenue' => [
                        round($buckets[self::TYPE_IN_HOUSE]['recognized_revenue_minor'] / 100, 2),
                        round($buckets[self::TYPE_VENDOR]['recognized_revenue_minor'] / 100, 2),
                    ],
                    'contribution' => [
                        round($buckets[self::TYPE_IN_HOUSE]['contribution_minor'] / 100, 2),
                        round($buckets[self::TYPE_VENDOR]['contribution_minor'] / 100, 2),
                    ],
                ],
                'top_stores' => [
                    'labels' => array_slice(array_column($storeList, 'store_name'), 0, 6),
                    'values' => array_map(fn ($r) => round($r['contribution_minor'] / 100, 2), array_slice($storeList, 0, 6)),
                ],
            ],
        ];
    }

    public function resolveStoreType(Booking $booking, ?Store $store): string
    {
        $snap = strtolower(trim((string) ($booking->store_ownership_snapshot ?? '')));
        if (in_array($snap, [self::TYPE_IN_HOUSE, self::TYPE_VENDOR], true)) {
            return $snap;
        }

        if ($store) {
            $own = strtolower(trim((string) ($store->ownership_type ?: $store->store_type ?: '')));
            if (
                in_array($own, ['my_store', 'in_house', 'in-house', 'inhouse', 'in_house_store', 'in-house store', 'company_owned', 'company', 'internal', 'owned'], true)
                || str_contains($own, 'in_house')
                || str_contains($own, 'in-house')
                || str_contains($own, 'inhouse')
            ) {
                return self::TYPE_IN_HOUSE;
            }
            if (
                in_array($own, ['vendor', 'vendor_owned', 'vendor_store', 'vendor store', 'partner', 'third_party'], true)
                || str_contains($own, 'vendor')
                || $store->vendor_id !== null
            ) {
                return self::TYPE_VENDOR;
            }
        }

        return self::TYPE_UNCLASSIFIED;
    }

    public function getStoreDetail(int $storeId, array $filters = []): array
    {
        $filters['store_id'] = $storeId;
        $report = $this->getReport($filters);
        $storeRow = collect($report['stores'])->firstWhere('store_id', $storeId);
        $currency = $report['currency'];

        $bookings = array_map(function ($b) use ($currency) {
            $b['revenue_formatted'] = $this->fmt($b['revenue_minor'], $currency);
            $b['store_share_formatted'] = $this->fmt($b['store_share_minor'], $currency);
            $b['dp_cost_formatted'] = $this->fmt($b['dp_cost_minor'], $currency);
            $b['gateway_fee_formatted'] = $this->fmt($b['gateway_fee_minor'], $currency);
            $b['refund_formatted'] = $this->fmt($b['refund_minor'], $currency);
            $b['contribution_formatted'] = $this->fmt($b['contribution_minor'], $currency);

            return $b;
        }, $report['bookings']);

        return [
            'period' => $report['period'],
            'currency' => $currency,
            'basis' => $report['basis'],
            'store' => $storeRow,
            'bookings' => $bookings,
        ];
    }

    public function exportCsvRows(array $filters = []): array
    {
        $report = $this->getReport($filters);
        $rows = [[
            'Period', 'Basis', 'Currency', 'Store', 'Store Type', 'Bookings',
            'Revenue', 'Store Share', 'Delivery Person Costs', 'Gateway Fees', 'Contribution',
        ]];

        foreach ($report['stores'] as $s) {
            $rows[] = [
                $report['period']['month_label'],
                strtoupper($report['basis']),
                $report['currency'],
                $this->csvSafe($s['store_name']),
                $s['store_type_label'],
                $s['bookings'],
                number_format($s['revenue_minor'] / 100, 2, '.', ''),
                number_format($s['store_share_minor'] / 100, 2, '.', ''),
                number_format($s['dp_cost_minor'] / 100, 2, '.', ''),
                number_format($s['gateway_fee_minor'] / 100, 2, '.', ''),
                number_format($s['contribution_minor'] / 100, 2, '.', ''),
            ];
        }

        return $rows;
    }

    private function csvSafe(string $val): string
    {
        return preg_match('/^[=+\-@]/', $val) ? ("'" . $val) : $val;
    }

    private function emptyBucket(string $label): array
    {
        return [
            'label' => $label,
            'bookings' => 0,
            'gross_revenue_minor' => 0,
            'verified_receipts_minor' => 0,
            'recognized_revenue_minor' => 0,
            'store_share_minor' => 0,
            'dp_cost_minor' => 0,
            'gateway_fee_minor' => 0,
            'refund_minor' => 0,
            'contribution_minor' => 0,
            'margin_pct' => null,
        ];
    }

    private function formatBucket(array $b, string $currency): array
    {
        $b['gross_revenue_formatted'] = $this->fmt($b['gross_revenue_minor'], $currency);
        $b['verified_receipts_formatted'] = $this->fmt($b['verified_receipts_minor'], $currency);
        $b['recognized_revenue_formatted'] = $this->fmt($b['recognized_revenue_minor'], $currency);
        $b['store_share_formatted'] = $this->fmt($b['store_share_minor'], $currency);
        $b['dp_cost_formatted'] = $this->fmt($b['dp_cost_minor'], $currency);
        $b['gateway_fee_formatted'] = $this->fmt($b['gateway_fee_minor'], $currency);
        $b['refund_formatted'] = $this->fmt($b['refund_minor'], $currency);
        $b['contribution_formatted'] = $this->fmt($b['contribution_minor'], $currency);

        return $b;
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            self::TYPE_IN_HOUSE => 'In-House Store',
            self::TYPE_VENDOR => 'Vendor Store',
            default => 'Unclassified Legacy',
        };
    }

    private function fmt(int $minor, string $currency): string
    {
        return $currency . ' ' . number_format($minor / 100, 2);
    }

    private function resolvePeriod(array $filters): array
    {
        $type = in_array(($filters['period_type'] ?? 'daily'), ['daily', 'monthly', 'yearly'], true)
            ? $filters['period_type']
            : 'daily';

        $dateStr = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($filters['date'] ?? ''))
            ? (string) $filters['date']
            : now()->format('Y-m-d');
        $monthStr = preg_match('/^\d{4}-\d{2}$/', (string) ($filters['month'] ?? ''))
            ? (string) $filters['month']
            : now()->format('Y-m');
        $yearStr = preg_match('/^\d{4}$/', (string) ($filters['year'] ?? ''))
            ? (string) $filters['year']
            : now()->format('Y');

        if ($type === 'daily') {
            $start = Carbon::createFromFormat('Y-m-d', $dateStr)->startOfDay();
            $end = $start->copy()->endOfDay();

            return [
                'type' => 'daily',
                'start' => $start,
                'end' => $end,
                'label' => $start->format('d M Y'),
                'date' => $dateStr,
                'month' => $start->format('Y-m'),
                'year' => $start->format('Y'),
                'prev_value' => $start->copy()->subDay()->format('Y-m-d'),
                'next_value' => $start->copy()->addDay()->format('Y-m-d'),
                'current_value' => now()->format('Y-m-d'),
            ];
        }

        if ($type === 'yearly') {
            $start = Carbon::createFromFormat('Y', $yearStr)->startOfYear();
            $end = $start->copy()->endOfYear();

            return [
                'type' => 'yearly',
                'start' => $start,
                'end' => $end,
                'label' => $start->format('Y'),
                'date' => $dateStr,
                'month' => $monthStr,
                'year' => $yearStr,
                'prev_value' => $start->copy()->subYear()->format('Y'),
                'next_value' => $start->copy()->addYear()->format('Y'),
                'current_value' => now()->format('Y'),
            ];
        }

        $start = Carbon::createFromFormat('Y-m', $monthStr)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return [
            'type' => 'monthly',
            'start' => $start,
            'end' => $end,
            'label' => $start->format('F Y'),
            'date' => $dateStr,
            'month' => $monthStr,
            'year' => $start->format('Y'),
            'prev_value' => $start->copy()->subMonth()->format('Y-m'),
            'next_value' => $start->copy()->addMonth()->format('Y-m'),
            'current_value' => now()->format('Y-m'),
        ];
    }

    private function buildBookingSummary($bookings, string $currency): array
    {
        $statusCounts = [];
        $finalizedBookings = [];
        $finalizedCount = 0;
        $completedCount = 0;
        $cancelledCount = 0;

        foreach ($bookings as $b) {
            $status = strtolower((string) ($b->status ?? 'unknown'));
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if ($b->finalized_at !== null || in_array($status, ['finalized', 'completed', 'delivered', 'ready_for_delivery'], true)) {
                $finalizedCount++;
                if (count($finalizedBookings) < 50) {
                    $finalizedBookings[] = [
                        'id' => $b->id,
                        'reference' => $b->booking_reference ?? ('#' . $b->id),
                        'store_name' => $b->assignedStore?->name ?? 'Unassigned',
                        'status' => $status,
                        'amount_formatted' => $this->fmt((int) ($b->final_amount_minor ?? $b->estimated_amount_minor ?? 0), $currency),
                        'date' => optional($b->created_at)->format('d M Y'),
                    ];
                }
            }

            if (in_array($status, ['completed', 'delivered'], true)) {
                $completedCount++;
            }
            if (str_contains($status, 'cancel')) {
                $cancelledCount++;
            }
        }

        return [
            'created_count' => $bookings->count(),
            'finalized_count' => $finalizedCount,
            'completed_count' => $completedCount,
            'cancelled_count' => $cancelledCount,
            'status_counts' => $statusCounts,
            'finalized_bookings' => $finalizedBookings,
        ];
    }

    private function buildPaymentsSummary(array $bookingIds, string $currency, $bookings): array
    {
        $stripeMinor = 0;
        $paypalMinor = 0;
        $codVerifiedMinor = 0;
        $pendingMinor = 0;
        $gatewayFeesMinor = 0;
        $stripeFeeMinor = 0;
        $paypalFeeMinor = 0;
        $otherFeeMinor = 0;
        $missingFeeCount = 0;
        $refundsMinor = (int) $bookings->sum('refunded_amount_minor');
        $transactions = [];
        $gatewayTransactions = [];

        if (! empty($bookingIds) && Schema::hasTable('booking_customer_payments')) {
            $rows = DB::table('booking_customer_payments')
                ->whereIn('booking_id', $bookingIds)
                ->where('currency', $currency)
                ->orderByDesc('id')
                ->get();

            foreach ($rows as $row) {
                $method = strtolower((string) ($row->payment_method ?? $row->gateway ?? 'other'));
                $status = strtolower((string) ($row->status ?? 'pending'));
                $amount = (int) ($row->amount_minor ?? 0);
                $rawFee = $row->stripe_fee_minor ?? null;
                $fee = (int) ($rawFee ?? 0);
                $isVerified = in_array($status, ['verified', 'confirmed', 'paid', 'succeeded', 'completed'], true);

                if ($isVerified) {
                    $gatewayFeesMinor += $fee;
                    $isOnline = str_contains($method, 'stripe') || str_contains($method, 'paypal');
                    if (str_contains($method, 'stripe')) {
                        $stripeMinor += $amount;
                        $stripeFeeMinor += $fee;
                    } elseif (str_contains($method, 'paypal')) {
                        $paypalMinor += $amount;
                        $paypalFeeMinor += $fee;
                    } elseif (str_contains($method, 'cod') || str_contains($method, 'cash')) {
                        $codVerifiedMinor += $amount;
                    } else {
                        $stripeMinor += $amount;
                        $otherFeeMinor += $fee;
                    }

                    if ($isOnline && $rawFee === null) {
                        $missingFeeCount++;
                    }

                    if ($isOnline && count($gatewayTransactions) < 50) {
                        $gatewayTransactions[] = [
                            'date' => isset($row->created_at) ? Carbon::parse($row->created_at)->format('d M Y') : '—',
                            'booking_id' => $row->booking_id,
                            'provider' => strtoupper($method),
                            'reference' => $row->payment_intent_id ?? $row->transaction_id ?? ('PAY-' . $row->id),
                            'gross_formatted' => $this->fmt($amount, $currency),
                            'fee_formatted' => $rawFee === null ? 'Fee Not Yet Available' : $this->fmt($fee, $currency),
                            'net_formatted' => $this->fmt(max(0, $amount - $fee), $currency),
                            'currency' => $currency,
                            'fee_status' => $rawFee === null ? 'unavailable' : 'verified',
                        ];
                    }
                } else {
                    $pendingMinor += $amount;
                }

                if (count($transactions) < 30) {
                    $transactions[] = [
                        'booking_id' => $row->booking_id,
                        'method' => strtoupper($method),
                        'status' => $status,
                        'amount_formatted' => $this->fmt($amount, $currency),
                        'fee_formatted' => $this->fmt($fee, $currency),
                    ];
                }
            }
        }

        return [
            'stripe_minor' => $stripeMinor,
            'stripe_formatted' => $this->fmt($stripeMinor, $currency),
            'paypal_minor' => $paypalMinor,
            'paypal_formatted' => $this->fmt($paypalMinor, $currency),
            'cod_verified_minor' => $codVerifiedMinor,
            'cod_verified_formatted' => $this->fmt($codVerifiedMinor, $currency),
            'pending_minor' => $pendingMinor,
            'pending_formatted' => $this->fmt($pendingMinor, $currency),
            'gateway_fees_minor' => $gatewayFeesMinor,
            'gateway_fees_formatted' => $this->fmt($gatewayFeesMinor, $currency),
            'stripe_fee_minor' => $stripeFeeMinor,
            'stripe_fee_formatted' => $this->fmt($stripeFeeMinor, $currency),
            'paypal_fee_minor' => $paypalFeeMinor,
            'paypal_fee_formatted' => $this->fmt($paypalFeeMinor, $currency),
            'other_fee_minor' => $otherFeeMinor,
            'other_fee_formatted' => $this->fmt($otherFeeMinor, $currency),
            'missing_fee_count' => $missingFeeCount,
            'gateway_transactions' => $gatewayTransactions,
            'refunds_minor' => $refundsMinor,
            'refunds_formatted' => $this->fmt($refundsMinor, $currency),
            'transactions' => $transactions,
        ];
    }

    private function buildDeliveryPersonSummary(array $bookingIds, Carbon $start, Carbon $end, string $currency): array
    {
        $collectionCount = 0;
        $collectionMinor = 0;
        $finalCount = 0;
        $finalMinor = 0;

        if (! empty($bookingIds) && Schema::hasTable('delivery_assignments') && Schema::hasColumn('delivery_assignments', 'earning_amount_minor')) {
            $assignments = DB::table('delivery_assignments')
                ->whereIn('booking_id', $bookingIds)
                ->whereIn('status', ['completed', 'handed_over', 'delivered'])
                ->get(['assignment_type', 'earning_amount_minor']);

            foreach ($assignments as $a) {
                $amt = (int) ($a->earning_amount_minor ?? 0);
                $type = strtolower((string) ($a->assignment_type ?? ''));
                if (str_contains($type, 'final') || str_contains($type, 'deliver')) {
                    $finalCount++;
                    $finalMinor += $amt;
                } else {
                    $collectionCount++;
                    $collectionMinor += $amt;
                }
            }
        }

        $totalEarnings = $collectionMinor + $finalMinor;
        $settledPayouts = 0;
        if (Schema::hasTable('delivery_person_withdrawals') && Schema::hasColumn('delivery_person_withdrawals', 'amount_minor')) {
            $settledPayouts = (int) DB::table('delivery_person_withdrawals')
                ->whereBetween('created_at', [$start, $end])
                ->whereIn('status', ['paid', 'settled', 'completed', 'approved'])
                ->sum('amount_minor');
        }

        return [
            'collection_jobs_count' => $collectionCount,
            'collection_earnings_minor' => $collectionMinor,
            'collection_earnings_formatted' => $this->fmt($collectionMinor, $currency),
            'final_delivery_jobs_count' => $finalCount,
            'final_delivery_earnings_minor' => $finalMinor,
            'final_delivery_earnings_formatted' => $this->fmt($finalMinor, $currency),
            'total_earnings_minor' => $totalEarnings,
            'total_earnings_formatted' => $this->fmt($totalEarnings, $currency),
            'settled_payouts_minor' => $settledPayouts,
            'settled_payouts_formatted' => $this->fmt($settledPayouts, $currency),
            'outstanding_liability_minor' => max(0, $totalEarnings - $settledPayouts),
            'outstanding_liability_formatted' => $this->fmt(max(0, $totalEarnings - $settledPayouts), $currency),
        ];
    }

    private function buildStorePayoutsSummary(int $vendorShareEarnedMinor, Carbon $start, Carbon $end, string $currency): array
    {
        $settledPayouts = 0;
        if (Schema::hasTable('store_withdrawals') && Schema::hasColumn('store_withdrawals', 'amount_minor')) {
            $settledPayouts = (int) DB::table('store_withdrawals')
                ->whereBetween('created_at', [$start, $end])
                ->whereIn('status', ['paid', 'settled', 'completed', 'approved'])
                ->sum('amount_minor');
        }

        return [
            'vendor_share_earned_minor' => $vendorShareEarnedMinor,
            'vendor_share_earned_formatted' => $this->fmt($vendorShareEarnedMinor, $currency),
            'settled_payouts_minor' => $settledPayouts,
            'settled_payouts_formatted' => $this->fmt($settledPayouts, $currency),
            'outstanding_liability_minor' => max(0, $vendorShareEarnedMinor - $settledPayouts),
            'outstanding_liability_formatted' => $this->fmt(max(0, $vendorShareEarnedMinor - $settledPayouts), $currency),
        ];
    }

    private function buildTrend($bookings, array $period): array
    {
        $grouped = [];
        foreach ($bookings as $b) {
            if (! $b->created_at) {
                continue;
            }
            $key = match ($period['type']) {
                'daily' => $b->created_at->format('H:00'),
                'yearly' => $b->created_at->format('M'),
                default => $b->created_at->format('d M'),
            };
            $grouped[$key] = ($grouped[$key] ?? 0) + ((int) ($b->final_amount_minor ?? $b->estimated_amount_minor ?? 0) / 100);
        }

        return [
            'labels' => array_keys($grouped),
            'values' => array_map(fn ($v) => round($v, 2), array_values($grouped)),
        ];
    }

    private function buildReconciliation(array $buckets, array $storeList, int $netContribution, array $paymentsSummary, string $search): array
    {
        $inHouseStoreSum = collect($storeList)->where('store_type', self::TYPE_IN_HOUSE)->sum('contribution_minor');
        $vendorStoreSum = collect($storeList)->where('store_type', self::TYPE_VENDOR)->sum('contribution_minor');
        $overallBucketSum = $buckets[self::TYPE_IN_HOUSE]['contribution_minor']
            + $buckets[self::TYPE_VENDOR]['contribution_minor']
            + $buckets[self::TYPE_UNCLASSIFIED]['contribution_minor'];

        $mathMatches = $search !== '' || (
            $inHouseStoreSum === $buckets[self::TYPE_IN_HOUSE]['contribution_minor']
            && $vendorStoreSum === $buckets[self::TYPE_VENDOR]['contribution_minor']
            && $overallBucketSum === $netContribution
        );

        $notes = ['Operating expenses (rent, salaries, utilities, supplies) are not tracked in the database.'];
        if (($paymentsSummary['missing_fee_count'] ?? 0) > 0) {
            $notes[] = $paymentsSummary['missing_fee_count'] . ' online payment(s) do not have recorded gateway processing fees yet.';
        }
        if (($buckets[self::TYPE_UNCLASSIFIED]['bookings'] ?? 0) > 0) {
            $notes[] = $buckets[self::TYPE_UNCLASSIFIED]['bookings'] . ' booking(s) belong to Unclassified Legacy stores.';
        }

        $status = ! $mathMatches ? 'needs_review' : 'incomplete_data';
        $statusLabel = ! $mathMatches
            ? 'Needs Review'
            : 'Reconciled on Recorded Data (Operating Costs Untracked)';

        return [
            'status' => $status,
            'status_label' => $statusLabel,
            'math_matches' => $mathMatches,
            'notes' => $notes,
        ];
    }
}
