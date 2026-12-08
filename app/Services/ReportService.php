<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StoreSetting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Susun laporan penjualan dan stok berdasarkan tanggal bayar.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters = [], bool $paginateTables = false, int $perPage = 10): array
    {
        $now = now();

        $periodRaw = $this->safeScalarString($filters['period'] ?? null);
        $parsedStart = $this->parseDate($this->safeScalarString($filters['start_date'] ?? null));
        $parsedEnd = $this->parseDate($this->safeScalarString($filters['end_date'] ?? null));

        $allowedPeriods = ['today', 'week', 'month', 'custom'];
        $period = in_array($periodRaw, $allowedPeriods, true) ? $periodRaw : '';

        if ($period === '') {
            $period = ($parsedStart !== null || $parsedEnd !== null) ? 'custom' : 'month';
        }

        [$rangeStart, $rangeEnd] = $this->resolveDateRange($period, $parsedStart, $parsedEnd, $now);

        $userIdRaw = $this->safeScalarString($filters['user_id'] ?? null);
        $userId = ctype_digit($userIdRaw) && (int) $userIdRaw > 0 && (int) $userIdRaw <= 2147483647
            ? (int) $userIdRaw
            : null;

        $methodRaw = strtolower($this->safeScalarString($filters['method'] ?? null));
        $method = in_array($methodRaw, ['cash', 'qris'], true) ? $methodRaw : '';

        $filteredCashier = $userId !== null
            ? User::query()->find($userId, ['id', 'name', 'role'])
            : null;

        if ($filteredCashier === null) {
            $userId = null;
        }

        $completedSalesSummary = DB::table('sales')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->selectRaw("
                COUNT(sales.id) as completed_count,
                COALESCE(SUM(sales.total_amount), 0) as total_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'cash' THEN sales.total_amount ELSE 0 END), 0) as cash_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'cash' THEN 1 ELSE 0 END), 0) as cash_count,
                COALESCE(SUM(CASE WHEN payments.method = 'qris' THEN sales.total_amount ELSE 0 END), 0) as qris_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'qris' THEN 1 ELSE 0 END), 0) as qris_count
            ")
            ->first();

        $completedCount = (int) ($completedSalesSummary->completed_count ?? 0);
        $totalRevenue = round((float) ($completedSalesSummary->total_revenue ?? 0), 2);
        $cashRevenue = round((float) ($completedSalesSummary->cash_revenue ?? 0), 2);
        $cashCount = (int) ($completedSalesSummary->cash_count ?? 0);
        $qrisRevenue = round((float) ($completedSalesSummary->qris_revenue ?? 0), 2);
        $qrisCount = (int) ($completedSalesSummary->qris_count ?? 0);
        $averageTransaction = $completedCount > 0 ? round($totalRevenue / $completedCount, 2) : 0.0;

        $grossProfitRow = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->selectRaw('COALESCE(SUM((sale_items.price - COALESCE(products.purchase_price, 0)) * sale_items.quantity), 0) as gross_profit_estimate')
            ->first();

        $grossProfitEstimate = round((float) ($grossProfitRow->gross_profit_estimate ?? 0), 2);

        $topProductsQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->groupBy('sale_items.product_id')
            ->selectRaw('
                sale_items.product_id,
                MAX(sale_items.product_name) as product_name,
                MAX(products.code) as product_code,
                MAX(products.unit) as unit,
                COALESCE(SUM(sale_items.quantity), 0) as total_quantity,
                COALESCE(SUM(sale_items.subtotal), 0) as total_revenue,
                COALESCE(SUM((sale_items.price - COALESCE(products.purchase_price, 0)) * sale_items.quantity), 0) as gross_profit_estimate
            ')
            ->orderByDesc('total_quantity')
            ->orderByDesc('total_revenue')
            ->orderBy('sale_items.product_id');

        $mapTopProductRow = fn (object $row): array => [
            'product_id' => (int) $row->product_id,
            'product_code' => (string) ($row->product_code ?? '-'),
            'product_name' => (string) $row->product_name,
            'unit' => (string) ($row->unit ?? 'pcs'),
            'total_quantity' => (int) $row->total_quantity,
            'total_revenue' => round((float) $row->total_revenue, 2),
            'gross_profit_estimate' => round((float) $row->gross_profit_estimate, 2),
        ];

        $transactionsQuery = Sale::query()
            ->with(['user', 'payment', 'items'])
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('sales.id')
            ->select('sales.*');

        if ($paginateTables) {
            $perPage = max(1, $perPage);
            $topPage = $this->resolveSafePage($filters['top_page'] ?? null);
            $txPage = $this->resolveSafePage($filters['tx_page'] ?? null);
            $basePaginationParams = array_filter([
                'period' => $period,
                'start_date' => $period === 'custom' ? $rangeStart->format('Y-m-d') : '',
                'end_date' => $period === 'custom' ? $rangeEnd->format('Y-m-d') : '',
                'user_id' => $userId !== null ? (string) $userId : '',
                'method' => $method,
            ], fn (string $val): bool => $val !== '');

            $topProducts = $topProductsQuery
                ->paginate($perPage, ['*'], 'top_page', $topPage)
                ->through($mapTopProductRow)
                ->appends(array_merge($basePaginationParams, $txPage > 1 ? ['tx_page' => $txPage] : []))
                ->fragment('produk-terlaris');

            // Pakai sales.* agar id transaksi tidak tertimpa payments.id dari join
            $transactions = $transactionsQuery
                ->paginate($perPage, ['sales.*'], 'tx_page', $txPage, $completedCount)
                ->appends(array_merge($basePaginationParams, $topPage > 1 ? ['top_page' => $topPage] : []))
                ->fragment('rincian-transaksi');
        } else {
            $topProducts = $topProductsQuery
                ->limit(20)
                ->get()
                ->map($mapTopProductRow)
                ->values()
                ->all();

            $transactions = $transactionsQuery->get();
        }

        $dailyRevenue = $this->buildDailySeries($rangeStart, $rangeEnd, $userId, $method);

        $pendingSummaryRow = DB::table('sales')
            ->leftJoin('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'pending')
            ->whereBetween('sales.transaction_date', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->selectRaw('COUNT(sales.id) as tx_count, COALESCE(SUM(sales.total_amount), 0) as total_amount')
            ->first();

        $cancelledSummaryRow = DB::table('sales')
            ->leftJoin('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'cancelled')
            ->whereBetween(DB::raw('COALESCE(sales.cancelled_at, sales.transaction_date)'), [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->selectRaw('COUNT(sales.id) as tx_count, COALESCE(SUM(sales.total_amount), 0) as total_amount')
            ->first();

        $stockSummary = $this->buildStockSummary();

        return [
            'filters' => [
                'period' => $period,
                'start_date' => $rangeStart->format('Y-m-d'),
                'end_date' => $rangeEnd->format('Y-m-d'),
                'user_id' => $userId !== null ? (string) $userId : '',
                'method' => $method,
                'cashier_name' => $filteredCashier?->name ?? 'Semua Kasir',
                'method_label' => match ($method) {
                    'cash' => 'Tunai',
                    'qris' => 'QRIS',
                    default => 'Semua Metode',
                },
                'period_label' => $this->formatPeriodLabel($period, $rangeStart, $rangeEnd),
                'range_start' => $rangeStart,
                'range_end' => $rangeEnd,
            ],
            'store_setting' => StoreSetting::current(),
            'total_revenue' => $totalRevenue,
            'completed_count' => $completedCount,
            'average_transaction' => $averageTransaction,
            'cash_revenue' => $cashRevenue,
            'cash_count' => $cashCount,
            'qris_revenue' => $qrisRevenue,
            'qris_count' => $qrisCount,
            'gross_profit_estimate' => $grossProfitEstimate,
            'daily_revenue' => $dailyRevenue,
            'top_products' => $topProducts,
            'transactions' => $transactions,
            'stock_summary' => $stockSummary,
            'pending_summary' => [
                'count' => (int) ($pendingSummaryRow->tx_count ?? 0),
                'total_amount' => round((float) ($pendingSummaryRow->total_amount ?? 0), 2),
            ],
            'cancelled_summary' => [
                'count' => (int) ($cancelledSummaryRow->tx_count ?? 0),
                'total_amount' => round((float) ($cancelledSummaryRow->total_amount ?? 0), 2),
            ],
        ];
    }

    /**
     * @return array<int, array{date: string, label: string, revenue: float, count: int}>
     */
    public function buildDailyRevenueSeries(int $days = 30, ?int $userId = null): array
    {
        $end = now()->endOfDay();
        $start = now()->subDays(max(1, $days) - 1)->startOfDay();

        return $this->buildDailySeries($start, $end, $userId, '');
    }

    /**
     * @return array<int, array{date: string, label: string, revenue: float, count: int}>
     */
    private function buildDailySeries(Carbon $rangeStart, Carbon $rangeEnd, ?int $userId, string $method): array
    {
        $rows = DB::table('sales')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$rangeStart, $rangeEnd])
            ->when($userId !== null, fn ($query) => $query->where('sales.user_id', $userId))
            ->when($method !== '', fn ($query) => $query->where('payments.method', $method))
            ->groupByRaw('DATE(payments.paid_at)')
            ->selectRaw('DATE(payments.paid_at) as paid_date, COUNT(sales.id) as tx_count, COALESCE(SUM(sales.total_amount), 0) as revenue')
            ->orderBy('paid_date')
            ->get()
            ->keyBy('paid_date');

        $daysCount = (int) $rangeStart->copy()->startOfDay()->diffInDays($rangeEnd->copy()->startOfDay()) + 1;
        if ($daysCount > 62) {
            return $rows->map(function (object $row): array {
                $dateObj = Carbon::parse((string) $row->paid_date);

                return [
                    'date' => $dateObj->format('Y-m-d'),
                    'label' => $dateObj->format('d/m'),
                    'revenue' => round((float) $row->revenue, 2),
                    'count' => (int) $row->tx_count,
                ];
            })->values()->all();
        }

        $series = [];
        $period = CarbonPeriod::create($rangeStart->copy()->startOfDay(), '1 day', $rangeEnd->copy()->startOfDay());

        foreach ($period as $day) {
            $dateKey = $day->format('Y-m-d');
            $row = $rows->get($dateKey);

            $series[] = [
                'date' => $dateKey,
                'label' => $day->format('d/m'),
                'revenue' => $row ? round((float) $row->revenue, 2) : 0.0,
                'count' => $row ? (int) $row->tx_count : 0,
            ];
        }

        return $series;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStockSummary(): array
    {
        $activeProducts = Product::query()
            ->active()
            ->with('category')
            ->orderBy('stock')
            ->orderBy('name')
            ->get();

        $inactiveCount = Product::query()->where('is_active', false)->count();

        /** @var Collection<int, Product> $lowStockItems */
        $lowStockItems = $activeProducts
            ->filter(fn (Product $product): bool => $product->isLowStock())
            ->values();

        $outOfStockCount = $activeProducts->where('stock', 0)->count();
        $healthyCount = $activeProducts->count() - $lowStockItems->count();

        $inventoryValuation = round((float) $activeProducts->sum(
            fn (Product $product): float => (float) $product->purchase_price * (int) $product->stock
        ), 2);

        $retailValuation = round((float) $activeProducts->sum(
            fn (Product $product): float => (float) $product->selling_price * (int) $product->stock
        ), 2);

        return [
            'active_count' => $activeProducts->count(),
            'inactive_count' => $inactiveCount,
            'healthy_stock_count' => max(0, $healthyCount),
            'low_stock_count' => $lowStockItems->count(),
            'out_of_stock_count' => $outOfStockCount,
            'inventory_valuation' => $inventoryValuation,
            'retail_valuation' => $retailValuation,
            'low_stock_items' => $lowStockItems,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveDateRange(string $period, ?Carbon $startDate, ?Carbon $endDate, Carbon $now): array
    {
        if ($period === 'today') {
            return [$now->copy()->startOfDay(), $now->copy()->endOfDay()];
        }

        if ($period === 'week') {
            return [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()];
        }

        if ($period === 'month') {
            return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()];
        }

        $start = $startDate?->copy() ?? $endDate?->copy() ?? $now->copy();
        $end = $endDate?->copy() ?? $startDate?->copy() ?? $now->copy();

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        return [$start->startOfDay(), $end->endOfDay()];
    }

    private function formatPeriodLabel(string $period, Carbon $start, Carbon $end): string
    {
        return match ($period) {
            'today' => 'Hari Ini ('.$start->format('d M Y').')',
            'week' => 'Minggu Ini ('.$start->format('d M Y').' s/d '.$end->format('d M Y').')',
            'month' => 'Bulan Ini ('.$start->format('d M Y').' s/d '.$end->format('d M Y').')',
            default => $start->isSameDay($end)
                ? 'Tanggal '.$start->format('d M Y')
                : 'Rentang '.$start->format('d M Y').' s/d '.$end->format('d M Y'),
        };
    }

    private function resolveSafePage(mixed $value): int
    {
        $raw = $this->safeScalarString($value);
        if (! ctype_digit($raw)) {
            return 1;
        }

        $page = (int) $raw;

        return $page >= 1 && $page <= 100000 ? $page : 1;
    }

    private function safeScalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function parseDate(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || (int) substr($value, 0, 4) < 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
