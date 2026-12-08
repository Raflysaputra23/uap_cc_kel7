<?php

namespace App\Http\Controllers;

use App\Http\Requests\CancelSaleRequest;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\ConfirmPaymentRequest;
use App\Http\Requests\UpdatePendingSaleItemsRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, ShiftService $shiftService): View
    {
        $user = $request->user();
        $activeShift = $shiftService->getActiveShift($user);
        $storeSetting = StoreSetting::current();

        $categories = Category::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $products = Product::query()
            ->active()
            ->with('category')
            ->orderBy('name')
            ->get();

        $pendingSales = $this->loadPendingSales($user);

        return view('pos.index', [
            'activeShift' => $activeShift,
            'storeSetting' => $storeSetting,
            'categories' => $categories,
            'productsPayload' => $products->map(fn (Product $product): array => $this->serializeProduct($product))->values()->all(),
            'pendingPayload' => $pendingSales->map(fn (Sale $sale): array => $this->serializeSale($sale))->values()->all(),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $search = $this->safeQueryString($request, 'search');
        if ($search === '') {
            $search = $this->safeQueryString($request, 'q');
        }
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $categoryIdRaw = $this->safeQueryString($request, 'category_id');
        $categoryId = ctype_digit($categoryIdRaw) && (int) $categoryIdRaw > 0 && (int) $categoryIdRaw <= 2147483647
            ? (int) $categoryIdRaw
            : null;

        $products = Product::query()
            ->active()
            ->with('category')
            ->when($search !== '', function ($query) use ($escapedSearch): void {
                $query->where(function ($subQuery) use ($escapedSearch): void {
                    $subQuery->where('name', 'ilike', "%{$escapedSearch}%")
                        ->orWhere('code', 'ilike', "%{$escapedSearch}%")
                        ->orWhere('barcode', 'ilike', "%{$escapedSearch}%");
                });
            })
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->orderBy('name')
            ->get();

        return response()->json([
            'products' => $products->map(fn (Product $product): array => $this->serializeProduct($product))->values(),
        ]);
    }

    public function pending(Request $request): JsonResponse
    {
        $pendingSales = $this->loadPendingSales($request->user());

        return response()->json([
            'pending_sales' => $pendingSales->map(fn (Sale $sale): array => $this->serializeSale($sale))->values(),
        ]);
    }

    public function checkout(CheckoutRequest $request, ShiftService $shiftService, SaleService $saleService): JsonResponse
    {
        $user = $request->user();
        $activeShift = $shiftService->getActiveShift($user);

        if ($activeShift === null) {
            throw ValidationException::withMessages([
                'shift' => 'Anda harus membuka shift kasir terlebih dahulu sebelum membuat transaksi.',
            ]);
        }

        $data = $request->validated();

        $sale = $saleService->createPendingCheckout(
            $user,
            $activeShift,
            $data['items'],
            (string) $data['method']
        );

        return response()->json([
            'message' => "Transaksi pending {$sale->invoice_number} berhasil dibuat.",
            'sale' => $this->serializeSale($sale),
        ], 201);
    }

    public function updatePendingItems(UpdatePendingSaleItemsRequest $request, Sale $sale, SaleService $saleService): JsonResponse
    {
        $this->authorize('updatePendingItems', $sale);

        $data = $request->validated();

        $updatedSale = $saleService->updatePendingItems(
            $sale,
            $data['items'],
            $request->user()
        );

        return response()->json([
            'message' => "Daftar barang {$updatedSale->invoice_number} berhasil diperbarui.",
            'sale' => $this->serializeSale($updatedSale),
        ]);
    }

    public function confirmPayment(ConfirmPaymentRequest $request, Sale $sale, SaleService $saleService): JsonResponse
    {
        $this->authorize('confirmPayment', $sale);

        $data = $request->validated();

        $confirmedSale = $saleService->confirmPayment(
            $sale,
            (string) $data['method'],
            (float) ($data['amount_paid'] ?? 0),
            $data['reference_number'] ?? null,
            $request->user(),
            $data['items'] ?? null
        );

        $storeSetting = StoreSetting::current();
        $payload = ReceiptController::buildReceiptPayload($confirmedSale, $storeSetting);
        $payload['message'] = "Pembayaran transaksi {$confirmedSale->invoice_number} berhasil dikonfirmasi.";

        return response()->json($payload);
    }

    public function cancelPending(CancelSaleRequest $request, Sale $sale, SaleService $saleService): JsonResponse
    {
        $this->authorize('cancelPending', $sale);

        $data = $request->validated();

        $cancelledSale = $saleService->cancelPending(
            $sale,
            (string) $data['reason'],
            $request->user()
        );

        return response()->json([
            'message' => "Transaksi pending {$cancelledSale->invoice_number} berhasil dibatalkan.",
            'sale' => $this->serializeSale($cancelledSale),
        ]);
    }

    /**
     * @return Collection<int, Sale>
     */
    private function loadPendingSales(User $user): Collection
    {
        return Sale::query()
            ->with(['items.product', 'payment', 'user'])
            ->where('status', 'pending')
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'category_name' => $product->category?->name ?? 'Umum',
            'code' => $product->code,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'selling_price' => round((float) $product->selling_price, 2),
            'stock' => (int) $product->stock,
            'min_stock' => (int) $product->min_stock,
            'is_low_stock' => $product->isLowStock(),
            'unit' => $product->unit,
            'image_url' => $product->imageUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatSalePayload(Sale $sale): array
    {
        $sale->loadMissing(['items.product', 'payment', 'user']);

        return [
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'user_id' => $sale->user_id,
            'cash_shift_id' => $sale->cash_shift_id,
            'transaction_date' => $sale->transaction_date?->toIso8601String(),
            'transaction_date_label' => $sale->transaction_date?->format('d M Y, H:i'),
            'total_amount' => round((float) $sale->total_amount, 2),
            'status' => $sale->status,
            'cancellation_reason' => $sale->cancellation_reason,
            'user' => $sale->user ? [
                'id' => $sale->user->id,
                'name' => $sale->user->name,
                'role' => $sale->user->role,
            ] : null,
            'payment' => $sale->payment ? [
                'id' => $sale->payment->id,
                'method' => $sale->payment->method,
                'amount_paid' => round((float) $sale->payment->amount_paid, 2),
                'change_amount' => round((float) $sale->payment->change_amount, 2),
                'payment_status' => $sale->payment->payment_status,
                'reference_number' => $sale->payment->reference_number,
                'paid_at' => $sale->payment->paid_at?->toIso8601String(),
                'paid_at_label' => $sale->payment->paid_at?->format('d M Y, H:i'),
            ] : null,
            'items' => $sale->items->map(fn (SaleItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'price' => round((float) $item->price, 2),
                'quantity' => (int) $item->quantity,
                'subtotal' => round((float) $item->subtotal, 2),
                'product_stock' => $item->product !== null ? (int) $item->product->stock : 0,
                'product_unit' => $item->product?->unit ?? 'pcs',
                'product_is_active' => $item->product !== null ? (bool) $item->product->is_active : false,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSale(Sale $sale): array
    {
        return self::formatSalePayload($sale);
    }

    private function safeQueryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }
}
