<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, ReportService $reportService): View
    {
        $user = $request->user();
        $storeSetting = StoreSetting::current();

        $activeShift = CashShift::query()
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->first();

        if ($user->isAdmin()) {
            return $this->renderAdminDashboard($request, $user->id, $activeShift, $storeSetting, $reportService);
        }

        return $this->renderKasirDashboard($user, $activeShift, $storeSetting);
    }

    private function renderAdminDashboard(
        Request $request,
        int $userId,
        ?CashShift $activeShift,
        StoreSetting $storeSetting,
        ReportService $reportService
    ): View {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $todayRow = DB::table('sales')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$todayStart, $todayEnd])
            ->selectRaw("
                COUNT(sales.id) as today_count,
                COALESCE(SUM(sales.total_amount), 0) as today_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'cash' THEN sales.total_amount ELSE 0 END), 0) as cash_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'qris' THEN sales.total_amount ELSE 0 END), 0) as qris_revenue
            ")
            ->first();

        $pendingCount = Sale::query()->where('status', 'pending')->count();

        $productRow = DB::table('products')
            ->selectRaw('
                COALESCE(SUM(CASE WHEN is_active = true THEN 1 ELSE 0 END), 0) as active_count,
                COALESCE(SUM(CASE WHEN is_active = true AND stock <= min_stock THEN 1 ELSE 0 END), 0) as low_stock_count,
                COALESCE(SUM(CASE WHEN is_active = true AND stock = 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count
            ')
            ->first();

        $lowStockProducts = Product::query()
            ->active()
            ->with('category')
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(8)
            ->get();

        $trend30Days = $reportService->buildDailyRevenueSeries(30);
        $trend7Days = array_slice($trend30Days, -7);

        $chartDaysRaw = $request->query('chart_days');
        $chartDays = is_scalar($chartDaysRaw) && trim((string) $chartDaysRaw) === '30' ? 30 : 7;

        $topProducts = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [now()->subDays(29)->startOfDay(), $todayEnd])
            ->groupBy('sale_items.product_id')
            ->selectRaw('
                sale_items.product_id,
                MAX(sale_items.product_name) as product_name,
                MAX(products.unit) as unit,
                COALESCE(SUM(sale_items.quantity), 0) as total_quantity,
                COALESCE(SUM(sale_items.subtotal), 0) as total_revenue
            ')
            ->orderByDesc('total_quantity')
            ->orderByDesc('total_revenue')
            ->limit(5)
            ->get();

        $latestTransactions = Sale::query()
            ->with(['user', 'payment'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return view('dashboard.admin', [
            'user' => $request->user(),
            'storeSetting' => $storeSetting,
            'activeShift' => $activeShift,
            'todaySummary' => [
                'count' => (int) ($todayRow->today_count ?? 0),
                'revenue' => round((float) ($todayRow->today_revenue ?? 0), 2),
                'cash_revenue' => round((float) ($todayRow->cash_revenue ?? 0), 2),
                'qris_revenue' => round((float) ($todayRow->qris_revenue ?? 0), 2),
            ],
            'pendingCount' => $pendingCount,
            'productStats' => [
                'active_count' => (int) ($productRow->active_count ?? 0),
                'low_stock_count' => (int) ($productRow->low_stock_count ?? 0),
                'out_of_stock_count' => (int) ($productRow->out_of_stock_count ?? 0),
            ],
            'lowStockProducts' => $lowStockProducts,
            'trend7Days' => $trend7Days,
            'trend30Days' => $trend30Days,
            'chartDays' => $chartDays,
            'topProducts' => $topProducts,
            'latestTransactions' => $latestTransactions,
        ]);
    }

    private function renderKasirDashboard(
        User $user,
        ?CashShift $activeShift,
        StoreSetting $storeSetting
    ): View {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $todayRow = DB::table('sales')
            ->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.user_id', $user->id)
            ->where('sales.status', 'completed')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$todayStart, $todayEnd])
            ->selectRaw("
                COUNT(sales.id) as today_count,
                COALESCE(SUM(sales.total_amount), 0) as today_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'cash' THEN sales.total_amount ELSE 0 END), 0) as cash_revenue,
                COALESCE(SUM(CASE WHEN payments.method = 'qris' THEN sales.total_amount ELSE 0 END), 0) as qris_revenue
            ")
            ->first();

        $pendingCount = Sale::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->count();

        $recentTransactions = Sale::query()
            ->with('payment')
            ->where('user_id', $user->id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return view('dashboard.kasir', [
            'user' => $user,
            'storeSetting' => $storeSetting,
            'activeShift' => $activeShift,
            'todaySummary' => [
                'count' => (int) ($todayRow->today_count ?? 0),
                'revenue' => round((float) ($todayRow->today_revenue ?? 0), 2),
                'cash_revenue' => round((float) ($todayRow->cash_revenue ?? 0), 2),
                'qris_revenue' => round((float) ($todayRow->qris_revenue ?? 0), 2),
            ],
            'pendingCount' => $pendingCount,
            'recentTransactions' => $recentTransactions,
        ]);
    }
}
