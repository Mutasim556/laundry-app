<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingOperationalItem;
use App\Models\Discount;
use App\Models\DiscountAuditLog;
use App\Models\DiscountTarget;
use App\Services\CurrencyService;
use App\Services\DiscountPricingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Admin\Models\Item;
use Modules\Admin\Models\ItemCategory;
use Modules\Admin\Models\Service;

class DiscountController extends Controller
{
    public function __construct(
        protected DiscountPricingService $discountService,
        protected CurrencyService $currencyService
    ) {}

    public function index(): View
    {
        return view('admin::discounts.index', [
            'services' => Service::query()->orderBy('name')->get(['id', 'name', 'price', 'item_category_id', 'item_id']),
            'categories' => ItemCategory::query()->orderBy('name')->get(['id', 'name']),
            'items' => Item::query()->orderBy('name')->get(['id', 'name']),
            'currencies' => ['GBP', 'USD', 'EUR', 'BDT'],
            'defaultCurrency' => $this->currencyService->code(),
            'summary' => $this->buildSummary(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'all');
        $targetFilter = (string) $request->query('target_type', 'all');
        $perPage = max(5, min(50, (int) $request->query('per_page', 15)));

        $query = Discount::query()->with('targets')->orderBy('priority')->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%');
            });
        }

        if (in_array($targetFilter, [DiscountTarget::TARGET_SERVICE, DiscountTarget::TARGET_CATEGORY, DiscountTarget::TARGET_ITEM], true)) {
            $query->whereHas('targets', fn ($q) => $q->where('target_type', $targetFilter));
        }

        $all = $query->get();
        $now = now();

        if ($statusFilter !== 'all') {
            $all = $all->filter(fn (Discount $d) => $d->effectiveStatus($now) === $statusFilter)->values();
        }

        $usageCounts = $this->getUsageCounts($all->pluck('id')->all());

        $page = max(1, (int) $request->query('page', 1));
        $total = $all->count();
        $nameMaps = $this->getTargetNameMaps();
        $rows = $all->slice(($page - 1) * $perPage, $perPage)->values()->map(function (Discount $d) use ($now, $usageCounts, $nameMaps) {
            return $this->formatDiscountRow($d, $now, $usageCounts[$d->id] ?? 0, false, $nameMaps);
        });

        return response()->json([
            'success' => true,
            'summary' => $this->buildSummary(),
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function show(Discount $discount): JsonResponse
    {
        $discount->load('targets', 'auditLogs');
        $usageCount = $this->getUsageCounts([$discount->id])[$discount->id] ?? 0;

        return response()->json([
            'success' => true,
            'discount' => $this->formatDiscountRow($discount, now(), $usageCount, true),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $adminId = auth('admin')->id();

        $discount = DB::transaction(function () use ($validated, $adminId) {
            $discount = Discount::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'discount_type' => $validated['discount_type'],
                'discount_value' => $validated['discount_value'],
                'fixed_scope' => $validated['fixed_scope'] ?? Discount::FIXED_SCOPE_PER_LINE,
                'currency' => strtoupper($validated['currency']),
                'priority' => $validated['priority'] ?? 100,
                'starts_at' => ! empty($validated['starts_at']) ? Carbon::parse($validated['starts_at'])->setTimezone(config('app.timezone')) : null,
                'ends_at' => ! empty($validated['ends_at']) ? Carbon::parse($validated['ends_at'])->setTimezone(config('app.timezone')) : null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'funding_type' => 'fresh_go',
                'notes' => $validated['notes'] ?? null,
                'created_by_admin_id' => $adminId,
                'updated_by_admin_id' => $adminId,
            ]);

            $this->syncTargets($discount, $validated['targets']);

            DiscountAuditLog::create([
                'discount_id' => $discount->id,
                'admin_id' => $adminId,
                'action' => 'created',
                'changes' => $validated,
            ]);

            return $discount->load('targets');
        });

        return response()->json([
            'success' => true,
            'message' => 'Discount created successfully.',
            'discount' => $this->formatDiscountRow($discount, now(), 0),
        ], 201);
    }

    public function update(Request $request, Discount $discount): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $adminId = auth('admin')->id();

        DB::transaction(function () use ($discount, $validated, $adminId) {
            $before = $discount->only(['name', 'discount_type', 'discount_value', 'fixed_scope', 'currency', 'starts_at', 'ends_at', 'is_active']);

            $discount->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'discount_type' => $validated['discount_type'],
                'discount_value' => $validated['discount_value'],
                'fixed_scope' => $validated['fixed_scope'] ?? Discount::FIXED_SCOPE_PER_LINE,
                'currency' => strtoupper($validated['currency']),
                'priority' => $validated['priority'] ?? $discount->priority,
                'starts_at' => ! empty($validated['starts_at']) ? Carbon::parse($validated['starts_at'])->setTimezone(config('app.timezone')) : null,
                'ends_at' => ! empty($validated['ends_at']) ? Carbon::parse($validated['ends_at'])->setTimezone(config('app.timezone')) : null,
                'is_active' => (bool) ($validated['is_active'] ?? $discount->is_active),
                'funding_type' => 'fresh_go',
                'notes' => $validated['notes'] ?? null,
                'updated_by_admin_id' => $adminId,
            ]);

            $this->syncTargets($discount, $validated['targets']);

            DiscountAuditLog::create([
                'discount_id' => $discount->id,
                'admin_id' => $adminId,
                'action' => 'updated',
                'changes' => ['before' => $before, 'after' => $validated],
            ]);
        });

        $discount->load('targets');
        $usageCount = $this->getUsageCounts([$discount->id])[$discount->id] ?? 0;

        return response()->json([
            'success' => true,
            'message' => 'Discount updated. Existing confirmed bookings keep their original snapshots.',
            'discount' => $this->formatDiscountRow($discount, now(), $usageCount),
        ]);
    }

    public function toggleStatus(Discount $discount): JsonResponse
    {
        $adminId = auth('admin')->id();
        $discount->is_active = ! $discount->is_active;
        $discount->updated_by_admin_id = $adminId;
        $discount->save();

        DiscountAuditLog::create([
            'discount_id' => $discount->id,
            'admin_id' => $adminId,
            'action' => $discount->is_active ? 'activated' : 'deactivated',
            'changes' => ['is_active' => $discount->is_active, 'effective_status' => $discount->effectiveStatus()],
        ]);

        $usageCount = $this->getUsageCounts([$discount->id])[$discount->id] ?? 0;

        return response()->json([
            'success' => true,
            'message' => $discount->is_active ? 'Discount activated.' : 'Discount deactivated.',
            'discount' => $this->formatDiscountRow($discount->load('targets'), now(), $usageCount),
        ]);
    }

    public function destroy(Discount $discount): JsonResponse
    {
        $adminId = auth('admin')->id();
        $used = ($this->getUsageCounts([$discount->id])[$discount->id] ?? 0) > 0;

        if ($used) {
            $discount->is_active = false;
            $discount->updated_by_admin_id = $adminId;
            $discount->save();
            $discount->delete();

            DiscountAuditLog::create([
                'discount_id' => $discount->id,
                'admin_id' => $adminId,
                'action' => 'archived',
                'changes' => ['reason' => 'Used in confirmed bookings; archived via soft delete.'],
            ]);

            return response()->json([
                'success' => true,
                'archived' => true,
                'message' => 'Discount has historical booking usage and was archived safely.',
            ]);
        }

        DiscountAuditLog::create([
            'discount_id' => $discount->id,
            'admin_id' => $adminId,
            'action' => 'deleted',
            'changes' => ['name' => $discount->name],
        ]);

        $discount->targets()->delete();
        $discount->forceDelete();

        return response()->json([
            'success' => true,
            'archived' => false,
            'message' => 'Unused discount deleted permanently.',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'quantity' => ['required', 'numeric', 'min:0.1', 'max:10000'],
            'discount_type' => ['required', Rule::in([Discount::TYPE_PERCENTAGE, Discount::TYPE_FIXED])],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'fixed_scope' => ['nullable', Rule::in([Discount::FIXED_SCOPE_PER_UNIT, Discount::FIXED_SCOPE_PER_LINE])],
            'currency' => ['required', 'string', 'max:10'],
        ]);

        if ($validated['discount_type'] === Discount::TYPE_PERCENTAGE && (float) $validated['discount_value'] > 100) {
            return response()->json(['success' => false, 'message' => 'Percentage discount cannot exceed 100%.'], 422);
        }

        /** @var Service $service */
        $service = Service::with(['category:id,name', 'item:id,name'])->findOrFail($validated['service_id']);
        $currency = strtoupper($validated['currency']);
        $qty = (float) $validated['quantity'];
        $unitMinor = $this->currencyService->toMinor((float) ($service->price ?? 0), $currency);
        $subtotalMinor = (int) round($unitMinor * $qty);

        $tempDiscount = new Discount([
            'name' => 'Preview Promotion',
            'discount_type' => $validated['discount_type'],
            'discount_value' => $validated['discount_value'],
            'fixed_scope' => $validated['fixed_scope'] ?? Discount::FIXED_SCOPE_PER_LINE,
            'currency' => $currency,
        ]);

        $savingsMinor = $this->discountService->computeSavingsMinor($tempDiscount, $subtotalMinor, $qty, $currency);
        $finalMinor = max(0, $subtotalMinor - $savingsMinor);

        return response()->json([
            'success' => true,
            'preview' => [
                'service_name' => $service->name,
                'item_name' => $service->item?->name ?? '—',
                'quantity' => $qty,
                'original_unit_formatted' => $this->currencyService->formatMinor($unitMinor, $currency),
                'original_subtotal_formatted' => $this->currencyService->formatMinor($subtotalMinor, $currency),
                'savings_formatted' => $this->currencyService->formatMinor($savingsMinor, $currency),
                'final_total_formatted' => $this->currencyService->formatMinor($finalMinor, $currency),
                'savings_minor' => $savingsMinor,
                'final_total_minor' => $finalMinor,
            ],
        ]);
    }

    protected function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::in([Discount::TYPE_PERCENTAGE, Discount::TYPE_FIXED])],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'fixed_scope' => ['nullable', Rule::in([Discount::FIXED_SCOPE_PER_UNIT, Discount::FIXED_SCOPE_PER_LINE])],
            'currency' => ['required', 'string', 'max:10'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.target_type' => ['required', Rule::in([DiscountTarget::TARGET_SERVICE, DiscountTarget::TARGET_CATEGORY, DiscountTarget::TARGET_ITEM])],
            'targets.*.selection_mode' => ['required', Rule::in([DiscountTarget::MODE_SINGLE, DiscountTarget::MODE_MULTIPLE, DiscountTarget::MODE_ALL])],
            'targets.*.target_ids' => ['nullable', 'array'],
            'targets.*.target_ids.*' => ['integer'],
        ]);

        if ($validated['discount_type'] === Discount::TYPE_PERCENTAGE && (float) $validated['discount_value'] > 100) {
            abort(response()->json([
                'message' => 'Percentage discount cannot exceed 100%.',
                'errors' => ['discount_value' => ['Percentage discount cannot exceed 100%.']],
            ], 422));
        }

        return $validated;
    }

    protected function syncTargets(Discount $discount, array $targetGroups): void
    {
        $discount->targets()->delete();

        foreach ($targetGroups as $group) {
            $type = $group['target_type'];
            $mode = $group['selection_mode'];
            if ($mode === DiscountTarget::MODE_ALL) {
                $discount->targets()->create([
                    'target_type' => $type,
                    'selection_mode' => DiscountTarget::MODE_ALL,
                    'target_id' => null,
                ]);
                continue;
            }

            $ids = array_values(array_unique(array_filter(array_map('intval', $group['target_ids'] ?? []))));
            foreach ($ids as $id) {
                $discount->targets()->create([
                    'target_type' => $type,
                    'selection_mode' => $mode,
                    'target_id' => $id,
                ]);
            }
        }
    }

    protected function buildSummary(): array
    {
        $all = Discount::query()->get();
        $now = now();
        $counts = ['total' => $all->count(), 'active' => 0, 'scheduled' => 0, 'expired' => 0, 'inactive' => 0];
        foreach ($all as $d) {
            $counts[$d->effectiveStatus($now)]++;
        }

        $savingsMinor = Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'discount_minor')
            ? (int) Booking::query()->sum('discount_minor')
            : 0;

        $counts['total_savings_formatted'] = $this->currencyService->formatMinor($savingsMinor, $this->currencyService->code());

        return $counts;
    }

    protected function getUsageCounts(array $discountIds): array
    {
        if (empty($discountIds) || ! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'discount_id')) {
            return [];
        }

        $bookingCounts = Booking::query()
            ->whereIn('discount_id', $discountIds)
            ->selectRaw('discount_id, COUNT(*) as cnt')
            ->groupBy('discount_id')
            ->pluck('cnt', 'discount_id')
            ->all();

        if (Schema::hasTable('booking_operational_items') && Schema::hasColumn('booking_operational_items', 'discount_id')) {
            $itemCounts = BookingOperationalItem::query()
                ->whereIn('discount_id', $discountIds)
                ->selectRaw('discount_id, COUNT(DISTINCT booking_id) as cnt')
                ->groupBy('discount_id')
                ->pluck('cnt', 'discount_id')
                ->all();

            foreach ($itemCounts as $did => $cnt) {
                $bookingCounts[$did] = max((int) ($bookingCounts[$did] ?? 0), (int) $cnt);
            }
        }

        return $bookingCounts;
    }

    protected function getTargetNameMaps(): array
    {
        return [
            DiscountTarget::TARGET_SERVICE => Service::query()->pluck('name', 'id')->all(),
            DiscountTarget::TARGET_CATEGORY => ItemCategory::query()->pluck('name', 'id')->all(),
            DiscountTarget::TARGET_ITEM => Item::query()->pluck('name', 'id')->all(),
        ];
    }

    protected function formatDiscountRow(Discount $d, Carbon $now, int $usageCount, bool $includeLogs = false, ?array $nameMaps = null): array
    {
        $nameMaps = $nameMaps ?? $this->getTargetNameMaps();
        $status = $d->effectiveStatus($now);
        $groupedTargets = [];
        foreach ($d->targets as $t) {
            $groupedTargets[$t->target_type] = $groupedTargets[$t->target_type] ?? [
                'target_type' => $t->target_type,
                'selection_mode' => $t->selection_mode,
                'target_ids' => [],
            ];
            if ($t->target_id) {
                $groupedTargets[$t->target_type]['target_ids'][] = $t->target_id;
            }
        }

        $targetSummary = collect($groupedTargets)->map(function ($g) use ($nameMaps) {
            $label = match ($g['target_type']) {
                DiscountTarget::TARGET_SERVICE => 'Service',
                DiscountTarget::TARGET_CATEGORY => 'Category',
                DiscountTarget::TARGET_ITEM => 'Item',
                default => ucfirst($g['target_type']),
            };

            if ($g['selection_mode'] === DiscountTarget::MODE_ALL) {
                return $label . ': All';
            }

            $map = $nameMaps[$g['target_type']] ?? [];
            $names = array_values(array_filter(array_map(fn ($id) => $map[$id] ?? ('#' . $id), $g['target_ids'])));
            if (count($names) > 3) {
                $shown = implode(', ', array_slice($names, 0, 3));

                return $label . ': ' . $shown . ' (+' . (count($names) - 3) . ' more)';
            }

            return $label . ': ' . ($names ? implode(', ', $names) : '0');
        })->implode(' · ');

        $row = [
            'id' => $d->id,
            'name' => $d->name,
            'description' => $d->description,
            'discount_type' => $d->discount_type,
            'discount_value' => (float) $d->discount_value,
            'value_label' => $this->discountService->formatBadge($d, $d->currency),
            'fixed_scope' => $d->fixed_scope,
            'currency' => $d->currency,
            'priority' => $d->priority,
            'starts_at' => $d->starts_at?->format('Y-m-d H:i'),
            'ends_at' => $d->ends_at?->format('Y-m-d H:i'),
            'starts_at_iso' => $d->starts_at?->toIso8601String(),
            'ends_at_iso' => $d->ends_at?->toIso8601String(),
            'starts_at_label' => $d->starts_at?->format('d M Y H:i') ?? 'Immediate',
            'ends_at_label' => $d->ends_at?->format('d M Y H:i') ?? 'No Expiry',
            'is_active' => $d->is_active,
            'effective_status' => $status,
            'target_summary' => $targetSummary ?: 'None',
            'targets' => array_values($groupedTargets),
            'usage_count' => $usageCount,
            'notes' => $d->notes,
        ];

        if ($includeLogs) {
            $row['audit_logs'] = $d->auditLogs->take(15)->map(fn ($l) => [
                'action' => $l->action,
                'admin_id' => $l->admin_id,
                'created_at' => optional($l->created_at)->format('d M Y H:i'),
            ])->values()->all();
        }

        return $row;
    }
}
