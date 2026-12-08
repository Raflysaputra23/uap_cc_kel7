<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    private const MAX_MONEY_VALUE = 9999999999.99;

    private const MAX_INT_VALUE = 2147483647;

    /**
     * @param  array<int, array{product_id: int|string, quantity: int|string}> 
     */
    public function createPendingCheckout(User $cashier, CashShift $shift, array $items, string $preferredMethod): Sale
    {
        $method = strtolower(trim($preferredMethod));
        if (! in_array($method, ['cash', 'qris'], true)) {
            throw ValidationException::withMessages([
                'method' => 'Metode pembayaran harus Tunai atau QRIS.',
            ]);
        }

        $mergedItems = $this->mergeOrderItems($items);

        return DB::transaction(function () use ($cashier, $shift, $mergedItems, $method): Sale {
            $lockedShift = CashShift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->first();

            if ($lockedShift === null || $lockedShift->user_id !== $cashier->id || ! $lockedShift->isOpen()) {
                throw ValidationException::withMessages([
                    'shift' => 'Anda harus membuka shift kasir yang aktif sebelum membuat transaksi.',
                ]);
            }

            $productIds = array_keys($mergedItems);
            sort($productIds);

            $products = Product::query()
                ->active()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->sharedLock()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => 'Satu atau lebih produk tidak ditemukan atau sudah dinonaktifkan.',
                ]);
            }

            $lineSnapshots = [];
            $totalAmount = 0.0;

            foreach ($mergedItems as $productId => $quantity) {
                $product = $products->get($productId);

                if ($product === null || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => 'Satu atau lebih produk tidak ditemukan atau sudah dinonaktifkan.',
                    ]);
                }

                if ((int) $product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Stok {$product->name} tidak mencukupi (tersedia {$product->stock} {$product->unit}).",
                    ]);
                }

                $unitPrice = round((float) $product->selling_price, 2);
                $subtotal = round($unitPrice * $quantity, 2);
                $totalAmount = round($totalAmount + $subtotal, 2);

                if ($totalAmount > self::MAX_MONEY_VALUE) {
                    throw ValidationException::withMessages([
                        'items' => 'Total transaksi melebihi batas maksimum sistem.',
                    ]);
                }

                $lineSnapshots[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'price' => $unitPrice,
                    'quantity' => $quantity,
                    'subtotal' => $subtotal,
                ];
            }

            $now = now();
            $invoiceNumber = $this->generateNextInvoiceNumber($now);

            $sale = Sale::create([
                'invoice_number' => $invoiceNumber,
                'user_id' => $cashier->id,
                'cash_shift_id' => $lockedShift->id,
                'transaction_date' => $now,
                'total_amount' => $totalAmount,
                'status' => 'pending',
            ]);

            foreach ($lineSnapshots as $line) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $line['product_id'],
                    'product_name' => $line['product_name'],
                    'price' => $line['price'],
                    'quantity' => $line['quantity'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            Payment::create([
                'sale_id' => $sale->id,
                'method' => $method,
                'amount_paid' => 0,
                'change_amount' => 0,
                'payment_status' => 'pending',
                'reference_number' => null,
                'paid_at' => null,
            ]);

            ActivityLogger::log(
                $cashier,
                'sale_pending_created',
                "Membuat transaksi pending {$invoiceNumber} senilai {$this->formatRupiah($totalAmount)} ({$this->methodLabel($method)})."
            );

            return $sale->load(['items.product', 'payment', 'user', 'cashShift']);
        });
    }

    /**
     * Simpan perubahan item transaksi pending ke antrean tanpa memotong stok.
     *
     * @param  array<int, array{sale_item_id: int|string, quantity: int|string}>  $items
     */
    public function updatePendingItems(Sale $sale, array $items, User $actor): Sale
    {
        $normalizedItems = $this->normalizePendingItemAdjustments($items);

        return DB::transaction(function () use ($sale, $normalizedItems, $actor): Sale {
            $lockedShift = null;
            if ($sale->cash_shift_id !== null) {
                $lockedShift = CashShift::query()
                    ->whereKey($sale->cash_shift_id)
                    ->lockForUpdate()
                    ->first();
            }

            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status !== 'pending') {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi ini tidak lagi berstatus pending.',
                ]);
            }

            if ($lockedSale->cash_shift_id !== null) {
                if ($lockedShift === null || $lockedShift->id !== $lockedSale->cash_shift_id) {
                    $lockedShift = CashShift::query()
                        ->whereKey($lockedSale->cash_shift_id)
                        ->lockForUpdate()
                        ->first();
                }

                if ($lockedShift === null || ! $lockedShift->isOpen()) {
                    throw ValidationException::withMessages([
                        'shift' => 'Shift kasir untuk transaksi ini sudah ditutup.',
                    ]);
                }
            }

            $lockedPayment = Payment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment !== null && $lockedPayment->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'sale' => 'Pembayaran transaksi ini sudah dikonfirmasi sebelumnya.',
                ]);
            }

            $adjustmentSummary = $this->applyPendingItemAdjustments($lockedSale, $normalizedItems, true);

            if ($adjustmentSummary !== null) {
                ActivityLogger::log(
                    $actor,
                    'sale_pending_items_updated',
                    "Menyesuaikan item transaksi pending {$lockedSale->invoice_number} ({$adjustmentSummary}). Total terbaru: {$this->formatRupiah((float) $lockedSale->total_amount)}."
                );
            }

            return $lockedSale->fresh(['items.product', 'payment', 'user', 'cashShift']);
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int|string, quantity: int|string}>|null  $adjustedItems
     */
    public function confirmPayment(
        Sale $sale,
        string $method,
        float $amountPaid,
        ?string $referenceNumber,
        User $actor,
        ?array $adjustedItems = null
    ): Sale {
        $normalizedMethod = strtolower(trim($method));
        if (! in_array($normalizedMethod, ['cash', 'qris'], true)) {
            throw ValidationException::withMessages([
                'method' => 'Metode pembayaran harus Tunai atau QRIS.',
            ]);
        }

        if (! is_finite($amountPaid) || $amountPaid < 0 || $amountPaid > self::MAX_MONEY_VALUE) {
            throw ValidationException::withMessages([
                'amount_paid' => 'Nominal pembayaran tidak valid.',
            ]);
        }

        $cleanReference = $normalizedMethod === 'qris'
            ? $this->normalizeOptionalReference($referenceNumber)
            : null;

        $normalizedAdjusted = $adjustedItems !== null
            ? $this->normalizePendingItemAdjustments($adjustedItems)
            : null;

        return DB::transaction(function () use ($sale, $normalizedMethod, $amountPaid, $cleanReference, $actor, $normalizedAdjusted): Sale {
            // Kunci CashShift sebelum Sale agar urutan lock konsisten.
            $lockedShift = null;
            if ($sale->cash_shift_id !== null) {
                $lockedShift = CashShift::query()
                    ->whereKey($sale->cash_shift_id)
                    ->lockForUpdate()
                    ->first();
            }

            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status !== 'pending') {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi ini tidak lagi berstatus pending.',
                ]);
            }

            if ($lockedSale->cash_shift_id !== null) {
                if ($lockedShift === null || $lockedShift->id !== $lockedSale->cash_shift_id) {
                    $lockedShift = CashShift::query()
                        ->whereKey($lockedSale->cash_shift_id)
                        ->lockForUpdate()
                        ->first();
                }

                if ($lockedShift === null || ! $lockedShift->isOpen()) {
                    throw ValidationException::withMessages([
                        'shift' => 'Shift kasir untuk transaksi ini sudah ditutup.',
                    ]);
                }
            }

            $lockedPayment = Payment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment !== null && $lockedPayment->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'sale' => 'Pembayaran transaksi ini sudah dikonfirmasi sebelumnya.',
                ]);
            }

            $adjustmentSummary = null;
            if ($normalizedAdjusted !== null) {
                // Terapkan penyesuaian item sebelum cek tagihan & potong stok
                $adjustmentSummary = $this->applyPendingItemAdjustments($lockedSale, $normalizedAdjusted, false);
            }

            $totalAmount = round((float) $lockedSale->total_amount, 2);

            if ($normalizedMethod === 'cash') {
                $normalizedAmountPaid = round($amountPaid, 2);
                if ($normalizedAmountPaid < $totalAmount) {
                    throw ValidationException::withMessages([
                        'amount_paid' => "Nominal bayar tunai kurang dari total tagihan ({$this->formatRupiah($totalAmount)}).",
                    ]);
                }
                $changeAmount = round($normalizedAmountPaid - $totalAmount, 2);
            } else {
                $normalizedAmountPaid = $totalAmount;
                $changeAmount = 0.0;
            }

            $saleItems = SaleItem::query()
                ->where('sale_id', $lockedSale->id)
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            if ($saleItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi tidak memiliki item untuk diproses.',
                ]);
            }

            $productIds = $saleItems->pluck('product_id')->unique()->sort()->values()->all();

            $lockedProducts = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $remainingStock = [];
            foreach ($lockedProducts as $productId => $lockedProduct) {
                $remainingStock[$productId] = (int) $lockedProduct->stock;
            }

            foreach ($saleItems as $item) {
                $product = $lockedProducts->get($item->product_id);

                if ($product === null || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'stock' => "Produk \"{$item->product_name}\" sudah tidak aktif dan tidak dapat diproses.",
                    ]);
                }

                $available = $remainingStock[$product->id] ?? 0;
                if ($available < $item->quantity) {
                    throw ValidationException::withMessages([
                        'stock' => "Stok {$item->product_name} tidak mencukupi (tersedia {$available} {$product->unit}, dibutuhkan {$item->quantity} {$product->unit}).",
                    ]);
                }

                $remainingStock[$product->id] = $available - $item->quantity;
            }

            foreach ($saleItems as $item) {
                $product = $lockedProducts->get($item->product_id);
                $stockBefore = (int) $product->stock;
                $stockAfter = $stockBefore - $item->quantity;

                $product->update(['stock' => $stockAfter]);
                $product->stock = $stockAfter;

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $actor->id,
                    'type' => 'sale',
                    'quantity' => $item->quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'reference_type' => 'sale',
                    'reference_id' => $lockedSale->id,
                    'reason' => null,
                    'description' => "Penjualan {$lockedSale->invoice_number}",
                ]);
            }

            $paidAt = now();

            if ($lockedPayment !== null) {
                $lockedPayment->update([
                    'method' => $normalizedMethod,
                    'amount_paid' => $normalizedAmountPaid,
                    'change_amount' => $changeAmount,
                    'payment_status' => 'paid',
                    'reference_number' => $cleanReference,
                    'paid_at' => $paidAt,
                ]);
            } else {
                Payment::create([
                    'sale_id' => $lockedSale->id,
                    'method' => $normalizedMethod,
                    'amount_paid' => $normalizedAmountPaid,
                    'change_amount' => $changeAmount,
                    'payment_status' => 'paid',
                    'reference_number' => $cleanReference,
                    'paid_at' => $paidAt,
                ]);
            }

            $lockedSale->update([
                'status' => 'completed',
            ]);

            $adjustmentNote = $adjustmentSummary !== null
                ? " Penyesuaian item: {$adjustmentSummary}."
                : '';

            ActivityLogger::log(
                $actor,
                'sale_completed',
                "Menyelesaikan pembayaran {$this->methodLabel($normalizedMethod)} untuk transaksi {$lockedSale->invoice_number} senilai {$this->formatRupiah($totalAmount)}.{$adjustmentNote}"
            );

            return $lockedSale->fresh(['items.product', 'payment', 'user', 'cashShift']);
        });
    }

    public function cancelPending(Sale $sale, string $reason, User $actor): Sale
    {
        $cleanReason = $this->requireReason($reason);

        return DB::transaction(function () use ($sale, $cleanReason, $actor): Sale {
            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status !== 'pending') {
                throw ValidationException::withMessages([
                    'sale' => 'Hanya transaksi berstatus pending yang dapat dibatalkan dengan aksi ini.',
                ]);
            }

            $lockedPayment = Payment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->first();

            $lockedSale->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $cleanReason,
            ]);

            if ($lockedPayment !== null) {
                $lockedPayment->update([
                    'payment_status' => 'failed',
                ]);
            }

            ActivityLogger::log(
                $actor,
                'sale_pending_cancelled',
                "Membatalkan transaksi pending {$lockedSale->invoice_number}. Alasan: {$cleanReason}."
            );

            return $lockedSale->fresh(['items', 'payment', 'user', 'cashShift', 'cancelledByUser']);
        });
    }

    public function cancelCompleted(Sale $sale, string $reason, User $admin): Sale
    {
        if (! $admin->isAdmin()) {
            throw new AuthorizationException('Hanya Admin yang dapat membatalkan transaksi yang sudah selesai.');
        }

        $cleanReason = $this->requireReason($reason);

        return DB::transaction(function () use ($sale, $cleanReason, $admin): Sale {
            $lockedShift = $sale->cash_shift_id !== null
                ? CashShift::query()->whereKey($sale->cash_shift_id)->lockForUpdate()->first()
                : null;

            $lockedSale = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi ini sudah dibatalkan sebelumnya.',
                ]);
            }

            if ($lockedSale->status !== 'completed') {
                throw ValidationException::withMessages([
                    'sale' => 'Hanya transaksi berstatus selesai yang dapat dibatalkan dengan aksi ini.',
                ]);
            }

            $lockedPayment = Payment::query()
                ->where('sale_id', $lockedSale->id)
                ->lockForUpdate()
                ->first();

            $saleItems = SaleItem::query()
                ->where('sale_id', $lockedSale->id)
                ->orderBy('product_id')
                ->orderBy('id')
                ->get();

            $productIds = $saleItems->pluck('product_id')->unique()->sort()->values()->all();

            $lockedProducts = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $projectedStock = [];
            foreach ($lockedProducts as $productId => $lockedProduct) {
                $projectedStock[$productId] = (int) $lockedProduct->stock;
            }

            foreach ($saleItems as $item) {
                $product = $lockedProducts->get($item->product_id);
                if ($product === null) {
                    continue;
                }

                $currentProjected = $projectedStock[$product->id] ?? 0;
                if ($item->quantity > self::MAX_INT_VALUE - $currentProjected) {
                    throw ValidationException::withMessages([
                        'stock' => "Pengembalian stok untuk {$item->product_name} melebihi batas maksimum stok sistem.",
                    ]);
                }

                $projectedStock[$product->id] = $currentProjected + $item->quantity;
            }

            $movementReason = mb_substr($cleanReason, 0, 100);

            foreach ($saleItems as $item) {
                $product = $lockedProducts->get($item->product_id);
                if ($product === null) {
                    continue;
                }

                $stockBefore = (int) $product->stock;
                $stockAfter = $stockBefore + $item->quantity;

                $product->update(['stock' => $stockAfter]);
                $product->stock = $stockAfter;

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $admin->id,
                    'type' => 'cancellation',
                    'quantity' => $item->quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'reference_type' => 'sale',
                    'reference_id' => $lockedSale->id,
                    'reason' => $movementReason,
                    'description' => "Pembatalan transaksi {$lockedSale->invoice_number}",
                ]);
            }

            $lockedSale->update([
                'status' => 'cancelled',
                'cancelled_by' => $admin->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $cleanReason,
            ]);

            if ($lockedPayment !== null) {
                $lockedPayment->update([
                    'payment_status' => 'refunded',
                ]);
            }

            $isFromClosedShift = $lockedShift !== null && ! $lockedShift->isOpen();

            $postShiftNote = $isFromClosedShift
                ? " (pengembalian dana pasca-shift di luar laci kasir aktif; shift #{$lockedSale->cash_shift_id} tetap tertutup dan tidak diubah)"
                : '';

            ActivityLogger::log(
                $admin,
                'sale_completed_cancelled',
                "Membatalkan transaksi selesai {$lockedSale->invoice_number}{$postShiftNote}. Alasan: {$cleanReason}."
            );

            return $lockedSale->fresh(['items', 'payment', 'user', 'cashShift', 'cancelledByUser']);
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int|string, quantity: int|string}>  $items
     * @return array<int, int>
     */
    private function normalizePendingItemAdjustments(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.',
            ]);
        }

        $normalized = [];

        foreach ($items as $entry) {
            if (! is_array($entry)) {
                throw ValidationException::withMessages([
                    'items' => 'Format penyesuaian daftar barang tidak valid.',
                ]);
            }

            $saleItemId = filter_var($entry['sale_item_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($entry['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($saleItemId === false || $saleItemId < 1 || $saleItemId > self::MAX_INT_VALUE) {
                throw ValidationException::withMessages([
                    'items' => 'Item transaksi yang dipilih tidak valid.',
                ]);
            }

            if ($quantity === false || $quantity < 1 || $quantity > self::MAX_INT_VALUE) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah barang minimal 1.',
                ]);
            }

            if (array_key_exists($saleItemId, $normalized)) {
                throw ValidationException::withMessages([
                    'items' => 'Terdapat item duplikat pada penyesuaian transaksi.',
                ]);
            }

            $normalized[$saleItemId] = $quantity;
        }

        return $normalized;
    }

    /**
     * Sinkronkan perubahan coret item dan qty pada transaksi pending.
     *
     * @param  array<int, int>  $normalizedItems
     */
    private function applyPendingItemAdjustments(Sale $lockedSale, array $normalizedItems, bool $checkIncreasedStock): ?string
    {
        $existingItems = SaleItem::query()
            ->where('sale_id', $lockedSale->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($existingItems->isEmpty()) {
            throw ValidationException::withMessages([
                'sale' => 'Transaksi tidak memiliki item untuk disesuaikan.',
            ]);
        }

        foreach ($normalizedItems as $saleItemId => $quantity) {
            if (! $existingItems->has($saleItemId)) {
                throw ValidationException::withMessages([
                    'items' => 'Item yang dipilih tidak terdaftar pada transaksi ini.',
                ]);
            }
        }

        $idsToDelete = [];
        $updates = [];
        $changes = [];
        $newTotalAmount = 0.0;
        $oldQtyByProduct = [];
        $newQtyByProduct = [];
        $productNamesById = [];

        foreach ($existingItems as $itemId => $existingItem) {
            $productId = (int) $existingItem->product_id;
            $oldQty = (int) $existingItem->quantity;
            $oldQtyByProduct[$productId] = ($oldQtyByProduct[$productId] ?? 0) + $oldQty;
            $productNamesById[$productId] = (string) $existingItem->product_name;

            if (! array_key_exists($itemId, $normalizedItems)) {
                $idsToDelete[] = $itemId;
                $changes[] = "hapus {$oldQty}x {$existingItem->product_name}";

                continue;
            }

            $newQty = $normalizedItems[$itemId];
            $newQtyByProduct[$productId] = ($newQtyByProduct[$productId] ?? 0) + $newQty;

            $unitPrice = round((float) $existingItem->price, 2);
            if ($newQty > 0 && $unitPrice > self::MAX_MONEY_VALUE / $newQty) {
                throw ValidationException::withMessages([
                    'items' => 'Total harga item melebihi batas maksimum sistem.',
                ]);
            }

            $newSubtotal = round($unitPrice * $newQty, 2);
            $newTotalAmount = round($newTotalAmount + $newSubtotal, 2);

            if ($newTotalAmount > self::MAX_MONEY_VALUE) {
                throw ValidationException::withMessages([
                    'items' => 'Total transaksi melebihi batas maksimum sistem.',
                ]);
            }

            if ($newQty !== $oldQty) {
                $updates[] = [
                    'model' => $existingItem,
                    'quantity' => $newQty,
                    'subtotal' => $newSubtotal,
                ];
                $changes[] = "ubah {$existingItem->product_name} {$oldQty}->{$newQty}";
            }
        }

        if ($checkIncreasedStock) {
            $increasedProductIds = [];
            foreach ($newQtyByProduct as $productId => $requiredQty) {
                if ($requiredQty > ($oldQtyByProduct[$productId] ?? 0)) {
                    $increasedProductIds[] = $productId;
                }
            }

            if ($increasedProductIds !== []) {
                sort($increasedProductIds);
                $lockedProducts = Product::query()
                    ->whereIn('id', $increasedProductIds)
                    ->orderBy('id')
                    ->sharedLock()
                    ->get()
                    ->keyBy('id');

                foreach ($increasedProductIds as $productId) {
                    $product = $lockedProducts->get($productId);
                    $requiredQty = $newQtyByProduct[$productId];
                    $label = $product?->name ?? ($productNamesById[$productId] ?? 'Produk');

                    if ($product === null || ! $product->is_active) {
                        throw ValidationException::withMessages([
                            'stock' => "Produk \"{$label}\" sudah tidak aktif dan jumlahnya tidak dapat ditambah.",
                        ]);
                    }

                    if ((int) $product->stock < $requiredQty) {
                        throw ValidationException::withMessages([
                            'stock' => "Stok {$product->name} tidak mencukupi (tersedia {$product->stock} {$product->unit}, dibutuhkan {$requiredQty} {$product->unit}).",
                        ]);
                    }
                }
            }
        }

        if ($changes === []) {
            return null;
        }

        if ($idsToDelete !== []) {
            SaleItem::query()
                ->where('sale_id', $lockedSale->id)
                ->whereIn('id', $idsToDelete)
                ->delete();
        }

        foreach ($updates as $row) {
            $row['model']->update([
                'quantity' => $row['quantity'],
                'subtotal' => $row['subtotal'],
            ]);
        }

        $lockedSale->update([
            'total_amount' => $newTotalAmount,
        ]);
        $lockedSale->total_amount = $newTotalAmount;

        return mb_substr(implode('; ', $changes), 0, 500);
    }

    /**
     * @param  array<int, array{product_id: int|string, quantity: int|string}>
     * @return array<int, int>
     */
    private function mergeOrderItems(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Keranjang belanja tidak boleh kosong.',
            ]);
        }

        $merged = [];

        foreach ($items as $entry) {
            if (! is_array($entry)) {
                throw ValidationException::withMessages([
                    'items' => 'Format item keranjang tidak valid.',
                ]);
            }

            $rawProductId = $entry['product_id'] ?? null;
            $rawQuantity = $entry['quantity'] ?? null;

            $productId = filter_var($rawProductId, FILTER_VALIDATE_INT);
            $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);

            if ($productId === false || $productId < 1 || $productId > self::MAX_INT_VALUE) {
                throw ValidationException::withMessages([
                    'items' => 'Produk pada keranjang tidak valid.',
                ]);
            }

            if ($quantity === false || $quantity < 1 || $quantity > self::MAX_INT_VALUE) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah produk pada keranjang minimal 1.',
                ]);
            }

            $existing = $merged[$productId] ?? 0;
            if ($quantity > self::MAX_INT_VALUE - $existing) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah produk pada keranjang melebihi batas maksimum sistem.',
                ]);
            }

            $merged[$productId] = $existing + $quantity;
        }

        return $merged;
    }

    private function generateNextInvoiceNumber(\DateTimeInterface $date): string
    {
        $prefix = 'INV-'.$date->format('Ymd').'-';

        $lockKey = (int) hexdec(substr(md5('kamart_invoice_'.$prefix), 0, 15));
        DB::selectOne('SELECT pg_advisory_xact_lock(?)', [$lockKey]);

        $latestInvoice = Sale::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByRaw('LENGTH(invoice_number) DESC')
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $nextSequence = 1;
        if (is_string($latestInvoice) && str_starts_with($latestInvoice, $prefix)) {
            $suffix = substr($latestInvoice, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix)) {
                $nextSequence = ((int) $suffix) + 1;
            }
        }

        return $prefix.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        return mb_substr($trimmed, 0, 500);
    }

    private function normalizeOptionalReference(?string $reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        $trimmed = trim($reference);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 100);
    }

    private function methodLabel(string $method): string
    {
        return $method === 'qris' ? 'QRIS' : 'Tunai';
    }

    private function formatRupiah(float $amount): string
    {
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.number_format($amount, $decimals, ',', '.');
    }
}
