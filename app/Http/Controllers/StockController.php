<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockAdjustmentRequest;
use App\Http\Requests\StockInRequest;
use App\Http\Requests\StockOutRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockController extends Controller
{
    public function index(Request $request): View
    {
        $tabRaw = $this->safeQueryString($request, 'tab');
        $productIdRaw = $this->safeQueryString($request, 'product_id');
        $productId = ctype_digit($productIdRaw) && (int) $productIdRaw > 0 && (int) $productIdRaw <= 2147483647
            ? (int) $productIdRaw
            : null;

        $typeRaw = $this->safeQueryString($request, 'type');
        $allowedTypes = ['in', 'out', 'adjustment', 'sale', 'cancellation'];
        $type = in_array($typeRaw, $allowedTypes, true) ? $typeRaw : '';

        $startDate = $this->safeDate($this->safeQueryString($request, 'start_date'));
        $endDate = $this->safeDate($this->safeQueryString($request, 'end_date'));

        $allowedTabs = ['in', 'out', 'adjustment', 'history'];
        $hasHistoryFilter = $productId !== null || $type !== '' || $startDate !== null || $endDate !== null || $request->has('page');

        $oldTab = $request->old('_stock_tab');
        $flashTab = session('active_tab');

        if (is_string($oldTab) && in_array($oldTab, $allowedTabs, true)) {
            $activeTab = $oldTab;
        } elseif (is_string($flashTab) && in_array($flashTab, $allowedTabs, true)) {
            $activeTab = $flashTab;
        } elseif (in_array($tabRaw, $allowedTabs, true)) {
            $activeTab = $tabRaw;
        } elseif ($hasHistoryFilter) {
            $activeTab = 'history';
        } else {
            $activeTab = 'in';
        }

        $products = Product::query()
            ->with('category')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'category_id', 'code', 'name', 'stock', 'min_stock', 'unit', 'is_active']);

        $lowStockProducts = $products
            ->filter(fn (Product $product): bool => $product->isLowStock())
            ->sortBy([
                ['stock', 'asc'],
                ['name', 'asc'],
            ])
            ->values();

        $historyProductId = $activeTab === 'history' ? $productId : null;
        $prefillProductId = $activeTab === 'in'
            && $productId !== null
            && $products->contains(fn (Product $product): bool => $product->id === $productId && $product->is_active)
            ? (string) $productId
            : '';

        $movements = StockMovement::query()
            ->with(['product.category', 'user'])
            ->when($historyProductId !== null, fn ($query) => $query->where('product_id', $historyProductId))
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($startDate !== null, fn ($query) => $query->where('created_at', '>=', $startDate->copy()->startOfDay()))
            ->when($endDate !== null, fn ($query) => $query->where('created_at', '<=', $endDate->copy()->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->appends(array_filter([
                'tab' => 'history',
                'product_id' => $historyProductId !== null ? (string) $historyProductId : null,
                'type' => $type !== '' ? $type : null,
                'start_date' => $startDate?->format('Y-m-d'),
                'end_date' => $endDate?->format('Y-m-d'),
            ], fn ($value): bool => $value !== null && $value !== ''));

        return view('stock.index', [
            'products' => $products,
            'lowStockProducts' => $lowStockProducts,
            'movements' => $movements,
            'activeTab' => $activeTab,
            'prefillProductId' => $prefillProductId,
            'quickReasons' => StockOutRequest::QUICK_REASONS,
            'filters' => [
                'product_id' => $historyProductId !== null ? (string) $historyProductId : '',
                'type' => $type,
                'start_date' => $startDate?->format('Y-m-d') ?? '',
                'end_date' => $endDate?->format('Y-m-d') ?? '',
            ],
            'stats' => [
                'active_products' => $products->where('is_active', true)->count(),
                'low_stock' => $lowStockProducts->count(),
                'out_of_stock' => $lowStockProducts->where('stock', 0)->count(),
            ],
        ]);
    }

    public function storeIn(StockInRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::findOrFail((int) $data['product_id']);

        $movement = $stockService->recordIn(
            $product,
            (int) $data['quantity'],
            $data['description'] ?? null,
            $request->user()
        );

        return redirect()
            ->route('stock.index')
            ->with('active_tab', 'in')
            ->with(
                'success',
                "Stok masuk untuk \"{$product->name}\" berhasil dicatat (+{$movement->quantity} {$product->unit}, stok akhir: {$movement->stock_after} {$product->unit})."
            );
    }

    public function storeOut(StockOutRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::findOrFail((int) $data['product_id']);

        $movement = $stockService->recordOut(
            $product,
            (int) $data['quantity'],
            (string) $data['reason'],
            $data['description'] ?? null,
            $request->user()
        );

        return redirect()
            ->route('stock.index')
            ->with('active_tab', 'out')
            ->with(
                'success',
                "Stok keluar untuk \"{$product->name}\" berhasil dicatat (-{$movement->quantity} {$product->unit}, stok akhir: {$movement->stock_after} {$product->unit})."
            );
    }

    public function storeAdjustment(StockAdjustmentRequest $request, StockService $stockService): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::findOrFail((int) $data['product_id']);

        $movement = $stockService->recordAdjustment(
            $product,
            (int) $data['actual_stock'],
            (string) $data['reason'],
            $data['description'] ?? null,
            $request->user()
        );

        return redirect()
            ->route('stock.index')
            ->with('active_tab', 'adjustment')
            ->with(
                'success',
                "Penyesuaian stok untuk \"{$product->name}\" berhasil dicatat (stok sebelum: {$movement->stock_before} {$product->unit}, stok aktual: {$movement->stock_after} {$product->unit})."
            );
    }

    private function safeQueryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private function safeDate(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || (int) substr($value, 0, 4) < 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);

            return $parsed->format('Y-m-d') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
