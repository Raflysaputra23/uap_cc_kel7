<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\StoreSetting;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    use AuthorizesRequests;

    public function data(Sale $sale): JsonResponse
    {
        $this->authorize('view', $sale);

        $sale->loadMissing(['items', 'payment', 'user']);

        if (! $this->isPaidSale($sale)) {
            return response()->json([
                'message' => 'Struk hanya tersedia untuk transaksi yang sudah lunas.',
            ], 422);
        }

        return response()->json(self::buildReceiptPayload($sale));
    }

    public function print(Request $request, Sale $sale): View|RedirectResponse|JsonResponse
    {
        $this->authorize('view', $sale);

        $sale->loadMissing(['items', 'payment', 'user']);

        if (! $this->isPaidSale($sale)) {
            $message = 'Struk hanya tersedia untuk transaksi yang sudah lunas.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()
                ->route('transactions.show', $sale)
                ->with('error', $message);
        }

        $storeSetting = StoreSetting::current();
        $paperSize = $storeSetting->receipt_paper_size === '80mm' ? '80mm' : '58mm';

        return view('transactions.receipt-print', [
            'sale' => $sale,
            'storeSetting' => $storeSetting,
            'paperSize' => $paperSize,
            'autoPrint' => $request->boolean('autoprint'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildReceiptPayload(Sale $sale, ?StoreSetting $storeSetting = null): array
    {
        $setting = $storeSetting ?? StoreSetting::current();
        $paperSize = $setting->receipt_paper_size === '80mm' ? '80mm' : '58mm';

        return [
            'sale' => PosController::formatSalePayload($sale),
            'receipt_url' => route('transactions.show', $sale),
            'print_url' => route('transactions.print', $sale),
            'store_setting' => [
                'store_name' => $setting->store_name,
                'address' => $setting->address,
                'phone' => $setting->phone,
                'logo_url' => $setting->logoUrl(),
                'qris_image_url' => $setting->qrisImageUrl(),
                'receipt_title' => $setting->receipt_title,
                'receipt_footer' => $setting->receipt_footer,
                'show_logo_on_receipt' => (bool) $setting->show_logo_on_receipt,
                'auto_print_receipt' => (bool) $setting->auto_print_receipt,
                'receipt_paper_size' => $paperSize,
            ],
            'auto_print_receipt' => (bool) $setting->auto_print_receipt,
            'receipt_paper_size' => $paperSize,
        ];
    }

    private function isPaidSale(Sale $sale): bool
    {
        return $sale->status === 'completed' && $sale->payment?->payment_status === 'paid';
    }
}
