<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\MyIncomeReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Admin\Models\Store;

class MyIncomeReportController extends Controller
{
    public function __construct(
        protected MyIncomeReportService $service
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $filters = [
            'period_type' => $request->query('period_type', 'daily'),
            'date' => $request->query('date', now()->format('Y-m-d')),
            'month' => $request->query('month', now()->format('Y-m')),
            'year' => $request->query('year', now()->format('Y')),
            'store_type' => $request->query('store_type', 'all'),
            'store_id' => $request->query('store_id'),
            'currency' => $request->query('currency', 'GBP'),
            'basis' => $request->query('basis', 'earned'),
            'search' => $request->query('search', ''),
        ];

        $report = $this->service->getReport($filters);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'report' => $report,
            ]);
        }

        $stores = Store::query()->orderBy('name')->get(['id', 'name', 'ownership_type']);

        return view('admin::reports.my-income', [
            'report' => $report,
            'stores' => $stores,
            'currencies' => ['GBP', 'USD', 'EUR', 'BDT'],
        ]);
    }

    public function storeDetail(Request $request, int $store): JsonResponse
    {
        $filters = [
            'period_type' => $request->query('period_type', 'daily'),
            'date' => $request->query('date', now()->format('Y-m-d')),
            'month' => $request->query('month', now()->format('Y-m')),
            'year' => $request->query('year', now()->format('Y')),
            'currency' => $request->query('currency', 'GBP'),
            'basis' => $request->query('basis', 'earned'),
        ];

        return response()->json([
            'success' => true,
            'detail' => $this->service->getStoreDetail($store, $filters),
        ]);
    }

    public function export(Request $request)
    {
        $filters = [
            'period_type' => $request->query('period_type', 'daily'),
            'date' => $request->query('date', now()->format('Y-m-d')),
            'month' => $request->query('month', now()->format('Y-m')),
            'year' => $request->query('year', now()->format('Y')),
            'store_type' => $request->query('store_type', 'all'),
            'store_id' => $request->query('store_id'),
            'currency' => $request->query('currency', 'GBP'),
            'basis' => $request->query('basis', 'earned'),
            'search' => $request->query('search', ''),
        ];

        $rows = $this->service->exportCsvRows($filters);
        $filename = 'my-income-report-' . ($filters['month'] ?: now()->format('Y-m')) . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
