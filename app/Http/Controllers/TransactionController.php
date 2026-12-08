<?php

namespace App\Http\Controllers;

use App\Http\Requests\CancelSaleRequest;
use App\Http\Requests\ConfirmPaymentRequest;
use App\Models\Sale;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\SaleService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $search = $this->safeQueryString($request, 'search');
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $statusRaw = $this->safeQueryString($request, 'status');
        $status = in_array($statusRaw, ['pending', 'completed', 'cancelled'], true) ? $statusRaw : '';

        $methodRaw = $this->safeQueryString($request, 'method');
        $method = in_array($methodRaw, ['cash', 'qris'], true) ? $methodRaw : '';

        $userIdRaw = $this->safeQueryString($request, 'user_id');
        $userIdFilter = $isAdmin && ctype_digit($userIdRaw) && (int) $userIdRaw > 0 && (int) $userIdRaw <= 2147483647
            ? (int) $userIdRaw
            : null;

        $startDate = $this->safeDate($this->safeQueryString($request, 'start_date'));
        $endDate = $this->safeDate($this->safeQueryString($request, 'end_date'));

        $sales = Sale::query()
            ->with(['payment', 'user', 'cashShift'])
            ->withCount('items')
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->when($isAdmin && $userIdFilter !== null, fn ($query) => $query->where('user_id', $userIdFilter))
            ->when($search !== '', fn ($query) => $query->where('invoice_number', 'ilike', "%{$escapedSearch}%"))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($method !== '', function ($query) use ($method): void {
                $query->whereHas('payment', fn ($paymentQuery) => $paymentQuery->where('method', $method));
            })
            ->when($startDate !== null, fn ($query) => $query->where('transaction_date', '>=', $startDate->copy()->startOfDay()))
            ->when($endDate !== null, fn ($query) => $query->where('transaction_date', '<=', $endDate->copy()->endOfDay()))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
                'status' => $status !== '' ? $status : null,
                'method' => $method !== '' ? $method : null,
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : null,
                'start_date' => $startDate?->format('Y-m-d'),
                'end_date' => $endDate?->format('Y-m-d'),
            ], fn ($value): bool => $value !== null));

        $statusCounts = Sale::query()
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $cashiers = $isAdmin
            ? User::query()->orderBy('name')->get(['id', 'name', 'role'])
            : collect();

        return view('transactions.index', [
            'sales' => $sales,
            'cashiers' => $cashiers,
            'isAdmin' => $isAdmin,
            'stats' => [
                'pending' => (int) ($statusCounts['pending'] ?? 0),
                'completed' => (int) ($statusCounts['completed'] ?? 0),
                'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
                'method' => $method,
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : '',
                'start_date' => $startDate?->format('Y-m-d') ?? '',
                'end_date' => $endDate?->format('Y-m-d') ?? '',
            ],
        ]);
    }

    public function show(Sale $sale): View
    {
        $this->authorize('view', $sale);

        $sale->load(['items.product', 'payment', 'user', 'cashShift', 'cancelledByUser']);

        return view('transactions.show', [
            'sale' => $sale,
            'storeSetting' => StoreSetting::current(),
        ]);
    }

    public function confirmPayment(
        ConfirmPaymentRequest $request,
        Sale $sale,
        SaleService $saleService
    ): RedirectResponse|JsonResponse {
        $this->authorize('confirmPayment', $sale);

        $data = $request->validated();

        $confirmedSale = $saleService->confirmPayment(
            $sale,
            (string) $data['method'],
            (float) ($data['amount_paid'] ?? 0),
            $data['reference_number'] ?? null,
            $request->user()
        );

        if ($request->expectsJson()) {
            $storeSetting = StoreSetting::current();
            $payload = ReceiptController::buildReceiptPayload($confirmedSale, $storeSetting);
            $payload['message'] = "Pembayaran transaksi {$confirmedSale->invoice_number} berhasil dikonfirmasi.";

            return response()->json($payload);
        }

        return redirect()
            ->route('transactions.show', $confirmedSale)
            ->with('success', "Pembayaran transaksi {$confirmedSale->invoice_number} berhasil dikonfirmasi lunas.");
    }

    public function cancelPending(
        CancelSaleRequest $request,
        Sale $sale,
        SaleService $saleService
    ): RedirectResponse|JsonResponse {
        $this->authorize('cancelPending', $sale);

        $data = $request->validated();

        $cancelledSale = $saleService->cancelPending(
            $sale,
            (string) $data['reason'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Transaksi pending {$cancelledSale->invoice_number} berhasil dibatalkan.",
                'sale' => $this->serializeSale($cancelledSale),
            ]);
        }

        return redirect()
            ->route('transactions.show', $cancelledSale)
            ->with('success', "Transaksi pending {$cancelledSale->invoice_number} berhasil dibatalkan.");
    }

    public function cancelCompleted(
        CancelSaleRequest $request,
        Sale $sale,
        SaleService $saleService
    ): RedirectResponse|JsonResponse {
        $this->authorize('cancelCompleted', $sale);

        $data = $request->validated();

        $cancelledSale = $saleService->cancelCompleted(
            $sale,
            (string) $data['reason'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Transaksi {$cancelledSale->invoice_number} berhasil dibatalkan dan stok dikembalikan.",
                'sale' => $this->serializeSale($cancelledSale),
            ]);
        }

        return redirect()
            ->route('transactions.show', $cancelledSale)
            ->with('success', "Transaksi {$cancelledSale->invoice_number} berhasil dibatalkan dan stok barang telah dikembalikan.");
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSale(Sale $sale): array
    {
        return PosController::formatSalePayload($sale);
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
