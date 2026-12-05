<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Discount;
use App\Models\DiscountTarget;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Models\Service;

class DiscountPricingService
{
    public function __construct(
        protected CurrencyService $currencyService
    ) {}

    public function getActiveDiscounts(?string $currency = null, ?Carbon $now = null): Collection
    {
        if (! Schema::hasTable('discounts')) {
            return collect();
        }

        $now = $now ?? now();

        $query = Discount::query()
            ->with('targets')
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });

        if ($currency !== null) {
            $cur = strtoupper($currency);
            $query->where(function ($q) use ($cur) {
                $q->where('discount_type', Discount::TYPE_PERCENTAGE)
                    ->orWhere('currency', $cur);
            });
        }

        return $query->orderBy('priority')->orderBy('id')->get();
    }

    public function matchesTarget(Discount $discount, array $lineContext): bool
    {
        $targets = $discount->relationLoaded('targets') ? $discount->targets : $discount->targets()->get();
        if ($targets->isEmpty()) {
            return false;
        }

        $serviceId = isset($lineContext['service_id']) ? (int) $lineContext['service_id'] : null;
        $categoryId = isset($lineContext['item_category_id']) ? (int) $lineContext['item_category_id'] : null;
        $itemId = isset($lineContext['item_id']) ? (int) $lineContext['item_id'] : null;

        foreach ($targets as $target) {
            if ($target->target_type === DiscountTarget::TARGET_SERVICE && $serviceId) {
                if ($target->selection_mode === DiscountTarget::MODE_ALL || (int) $target->target_id === $serviceId) {
                    return true;
                }
            }
            if ($target->target_type === DiscountTarget::TARGET_CATEGORY && $categoryId) {
                if ($target->selection_mode === DiscountTarget::MODE_ALL || (int) $target->target_id === $categoryId) {
                    return true;
                }
            }
            if ($target->target_type === DiscountTarget::TARGET_ITEM && $itemId) {
                if ($target->selection_mode === DiscountTarget::MODE_ALL || (int) $target->target_id === $itemId) {
                    return true;
                }
            }
        }

        return false;
    }

    public function computeSavingsMinor(Discount $discount, int $lineSubtotalMinor, float $units, string $currency): int
    {
        if ($lineSubtotalMinor <= 0) {
            return 0;
        }

        if ($discount->discount_type === Discount::TYPE_PERCENTAGE) {
            $pct = max(0.0, min(100.0, (float) $discount->discount_value));
            $savings = (int) round($lineSubtotalMinor * ($pct / 100.0));

            return max(0, min($lineSubtotalMinor, $savings));
        }

        if (strtoupper((string) $discount->currency) !== strtoupper($currency)) {
            return 0;
        }

        $fixedMinor = $this->currencyService->toMinor((float) $discount->discount_value, $currency);
        $raw = $discount->fixed_scope === Discount::FIXED_SCOPE_PER_UNIT
            ? (int) round($fixedMinor * max(1.0, $units))
            : $fixedMinor;

        return max(0, min($lineSubtotalMinor, $raw));
    }

    /**
     * Evaluate a single line against active discounts.
     * Conflict policy: highest actual monetary savings wins; tie-breaker: priority ASC, id ASC.
     */
    public function evaluateLine(array $lineContext, Collection $activeDiscounts, string $currency): array
    {
        $subtotalMinor = max(0, (int) ($lineContext['line_subtotal_minor'] ?? 0));
        $units = (float) ($lineContext['units'] ?? 1.0);

        $best = null;
        $bestSavings = 0;

        foreach ($activeDiscounts as $discount) {
            if (! $this->matchesTarget($discount, $lineContext)) {
                continue;
            }
            $savings = $this->computeSavingsMinor($discount, $subtotalMinor, $units, $currency);
            if ($savings <= 0) {
                continue;
            }

            if (
                $best === null
                || $savings > $bestSavings
                || ($savings === $bestSavings && (
                    $discount->priority < $best->priority
                    || ($discount->priority === $best->priority && $discount->id < $best->id)
                ))
            ) {
                $best = $discount;
                $bestSavings = $savings;
            }
        }

        $finalLineMinor = max(0, $subtotalMinor - $bestSavings);

        return [
            'discount_id' => $best?->id,
            'discount_name' => $best?->name,
            'discount_type' => $best?->discount_type,
            'discount_value' => $best ? (float) $best->discount_value : null,
            'fixed_scope' => $best?->fixed_scope,
            'funding_type' => $best?->funding_type ?? 'fresh_go',
            'badge_text' => $best ? $this->formatBadge($best, $currency) : null,
            'original_line_minor' => $subtotalMinor,
            'discount_amount_minor' => $bestSavings,
            'final_line_minor' => $finalLineMinor,
            'ends_at' => $best?->ends_at?->toIso8601String(),
        ];
    }

    public function evaluateServiceBadge(Service $service, ?string $currency = null, ?Collection $preloadedDiscounts = null): ?array
    {
        $currency = strtoupper($currency ?? $this->currencyService->code());
        $active = $preloadedDiscounts ?? $this->getActiveDiscounts($currency);
        if ($active->isEmpty()) {
            return null;
        }

        $unitMinor = $this->currencyService->toMinor((float) ($service->price ?? 0), $currency);
        if ($unitMinor <= 0) {
            return null;
        }

        $res = $this->evaluateLine([
            'service_id' => $service->id,
            'item_category_id' => $service->item_category_id,
            'item_id' => $service->item_id,
            'line_subtotal_minor' => $unitMinor,
            'units' => 1.0,
        ], $active, $currency);

        if ($res['discount_amount_minor'] <= 0) {
            return null;
        }

        return [
            'discount_id' => $res['discount_id'],
            'name' => $res['discount_name'],
            'badge_text' => $res['badge_text'],
            'original_price_minor' => $unitMinor,
            'original_price_formatted' => $this->currencyService->formatMinor($unitMinor, $currency),
            'discount_amount_minor' => $res['discount_amount_minor'],
            'discount_amount_formatted' => $this->currencyService->formatMinor($res['discount_amount_minor'], $currency),
            'discounted_price_minor' => $res['final_line_minor'],
            'discounted_price_formatted' => $this->currencyService->formatMinor($res['final_line_minor'], $currency),
            'ends_at' => $res['ends_at'],
        ];
    }

    public function evaluateCategoryBadge(int $categoryId, ?string $currency = null, ?Collection $preloadedDiscounts = null): ?array
    {
        $currency = strtoupper($currency ?? $this->currencyService->code());
        $active = $preloadedDiscounts ?? $this->getActiveDiscounts($currency);
        if ($active->isEmpty()) {
            return null;
        }

        foreach ($active as $discount) {
            if ($this->matchesTarget($discount, ['item_category_id' => $categoryId])) {
                return [
                    'discount_id' => $discount->id,
                    'name' => $discount->name,
                    'badge_text' => $this->formatBadge($discount, $currency),
                    'ends_at' => $discount->ends_at?->toIso8601String(),
                ];
            }
        }

        return null;
    }

    public function getApplicableDiscountsForBooking(Booking $booking): Collection
    {
        $currency = strtoupper((string) ($booking->currency ?: $this->currencyService->code()));
        if ($booking->confirmed_at !== null) {
            $refTime = $booking->confirmed_at;
            $snapIds = collect($booking->discount_snapshot['promotions'] ?? [])
                ->pluck('discount_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (empty($snapIds) && $booking->discount_id) {
                $snapIds = [(int) $booking->discount_id];
            }

            $snapDiscounts = ! empty($snapIds)
                ? Discount::withTrashed()->with('targets')->whereIn('id', $snapIds)->get()
                : collect();

            $activeAtConfirm = Discount::query()
                ->with('targets')
                ->where('is_active', true)
                ->where('created_at', '<=', $refTime)
                ->where(function ($q) use ($refTime) {
                    $q->whereNull('starts_at')->orWhere('starts_at', '<=', $refTime);
                })
                ->where(function ($q) use ($refTime) {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>=', $refTime);
                })
                ->where(function ($q) use ($currency) {
                    $q->where('discount_type', Discount::TYPE_PERCENTAGE)->orWhere('currency', $currency);
                })
                ->get();

            return $snapDiscounts->merge($activeAtConfirm)->unique('id')->sortBy([
                ['priority', 'asc'],
                ['id', 'asc'],
            ])->values();
        }

        return $this->getActiveDiscounts($currency);
    }

    public function applyDiscountsToOperationalBooking(Booking $booking): array
    {
        $currency = strtoupper((string) ($booking->currency ?: $this->currencyService->code()));
        $active = $this->getApplicableDiscountsForBooking($booking);
        $items = $booking->operationalItems()->get();

        $totalOriginalMinor = 0;
        $totalDiscountMinor = 0;
        $appliedPromotions = [];

        foreach ($items as $item) {
            $lineSubtotal = $item->computeLineTotalMinor();
            $units = $item->pricing_mode === 'weight'
                ? max(1.0, (float) ($item->weight_kg ?? 1))
                : max(1, (int) ($item->quantity ?? 1));

            $eval = $this->evaluateLine([
                'service_id' => $item->service_id,
                'item_category_id' => $item->item_category_id,
                'item_id' => $item->item_id,
                'line_subtotal_minor' => $lineSubtotal,
                'units' => $units,
            ], $active, $currency);

            $item->original_line_total_minor = $lineSubtotal;
            $item->discount_id = $eval['discount_id'];
            $item->discount_name = $eval['discount_name'];
            $item->discount_type = $eval['discount_type'];
            $item->discount_value = $eval['discount_value'];
            $item->discount_amount_minor = $eval['discount_amount_minor'];
            $item->save();

            $totalOriginalMinor += $lineSubtotal;
            $totalDiscountMinor += $eval['discount_amount_minor'];

            if ($eval['discount_id']) {
                $appliedPromotions[$eval['discount_id']] = [
                    'discount_id' => $eval['discount_id'],
                    'name' => $eval['discount_name'],
                    'discount_type' => $eval['discount_type'],
                    'discount_value' => $eval['discount_value'],
                    'funding_type' => $eval['funding_type'],
                    'savings_minor' => ($appliedPromotions[$eval['discount_id']]['savings_minor'] ?? 0) + $eval['discount_amount_minor'],
                ];
            }
        }

        $primaryDiscountId = ! empty($appliedPromotions) ? array_key_first($appliedPromotions) : null;
        $snapshot = [
            'currency' => $currency,
            'original_subtotal_minor' => $totalOriginalMinor,
            'total_discount_minor' => $totalDiscountMinor,
            'discounted_subtotal_minor' => max(0, $totalOriginalMinor - $totalDiscountMinor),
            'promotions' => array_values($appliedPromotions),
            'captured_at' => now()->toIso8601String(),
        ];

        return [
            'discount_id' => $primaryDiscountId,
            'discount_minor' => $totalDiscountMinor,
            'discount_snapshot' => $snapshot,
        ];
    }

    public function formatBadge(Discount $discount, string $currency): string
    {
        if ($discount->discount_type === Discount::TYPE_PERCENTAGE) {
            $val = rtrim(rtrim(number_format((float) $discount->discount_value, 2, '.', ''), '0'), '.');

            return $val . '% OFF';
        }

        return $this->currencyService->formatMoney((float) $discount->discount_value, $currency) . ' OFF';
    }
}
