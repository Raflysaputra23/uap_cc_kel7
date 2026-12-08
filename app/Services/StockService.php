<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    private const MAX_STOCK_VALUE = 2147483647;

    public function recordIn(Product $product, int $quantity, ?string $description, User $actor): StockMovement
    {
        $this->assertValidPositiveQuantity($quantity, 'Jumlah barang masuk minimal 1.');
        $cleanDescription = $this->normalizeOptionalText($description);

        return DB::transaction(function () use ($product, $quantity, $cleanDescription, $actor): StockMovement {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $stockBefore = (int) $lockedProduct->stock;

            if ($quantity > self::MAX_STOCK_VALUE - $stockBefore) {
                throw ValidationException::withMessages([
                    'quantity' => 'Jumlah barang masuk menyebabkan stok melebihi batas maksimum sistem.',
                ]);
            }

            $stockAfter = $stockBefore + $quantity;
            $lockedProduct->update(['stock' => $stockAfter]);

            $movement = StockMovement::create([
                'product_id' => $lockedProduct->id,
                'user_id' => $actor->id,
                'type' => 'in',
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => null,
                'reference_id' => null,
                'reason' => null,
                'description' => $cleanDescription,
            ]);

            $noteSuffix = $cleanDescription !== null ? " Catatan: {$cleanDescription}." : '';

            ActivityLogger::log(
                $actor,
                'stock_in',
                "Menambah stok {$lockedProduct->code} ({$lockedProduct->name}) sebanyak {$quantity} {$lockedProduct->unit} dari {$stockBefore} menjadi {$stockAfter}.{$noteSuffix}"
            );

            return $movement;
        });
    }

    public function recordOut(Product $product, int $quantity, string $reason, ?string $description, User $actor): StockMovement
    {
        $this->assertValidPositiveQuantity($quantity, 'Jumlah barang keluar minimal 1.');
        $cleanReason = $this->requireReason($reason, 'Alasan barang keluar wajib diisi.');
        $cleanDescription = $this->normalizeOptionalText($description);

        return DB::transaction(function () use ($product, $quantity, $cleanReason, $cleanDescription, $actor): StockMovement {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $stockBefore = (int) $lockedProduct->stock;

            if ($quantity > $stockBefore) {
                throw ValidationException::withMessages([
                    'quantity' => "Jumlah barang keluar ({$quantity}) melebihi stok tersedia untuk {$lockedProduct->name} ({$stockBefore} {$lockedProduct->unit}).",
                ]);
            }

            $stockAfter = $stockBefore - $quantity;
            $lockedProduct->update(['stock' => $stockAfter]);

            $movement = StockMovement::create([
                'product_id' => $lockedProduct->id,
                'user_id' => $actor->id,
                'type' => 'out',
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => null,
                'reference_id' => null,
                'reason' => $cleanReason,
                'description' => $cleanDescription,
            ]);

            ActivityLogger::log(
                $actor,
                'stock_out',
                "Mengurangi stok {$lockedProduct->code} ({$lockedProduct->name}) sebanyak {$quantity} {$lockedProduct->unit} dari {$stockBefore} menjadi {$stockAfter}. Alasan: {$cleanReason}."
            );

            return $movement;
        });
    }

    public function recordAdjustment(Product $product, int $actualStock, string $reason, ?string $description, User $actor): StockMovement
    {
        if ($actualStock < 0) {
            throw ValidationException::withMessages([
                'actual_stock' => 'Stok aktual tidak boleh bernilai negatif.',
            ]);
        }

        if ($actualStock > self::MAX_STOCK_VALUE) {
            throw ValidationException::withMessages([
                'actual_stock' => 'Stok aktual melebihi batas maksimum sistem.',
            ]);
        }

        $cleanReason = $this->requireReason($reason, 'Alasan penyesuaian stok wajib diisi.');
        $cleanDescription = $this->normalizeOptionalText($description);

        return DB::transaction(function () use ($product, $actualStock, $cleanReason, $cleanDescription, $actor): StockMovement {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $stockBefore = (int) $lockedProduct->stock;
            $stockAfter = $actualStock;
            $difference = $stockAfter - $stockBefore;
            $quantity = abs($difference);

            if ($difference > 0) {
                $directionText = "Penambahan stok (+{$quantity} {$lockedProduct->unit})";
            } elseif ($difference < 0) {
                $directionText = "Pengurangan stok (-{$quantity} {$lockedProduct->unit})";
            } else {
                $directionText = "Stok sesuai catatan sistem (0 {$lockedProduct->unit})";
            }

            $storedDescription = $cleanDescription !== null
                ? "{$directionText}: {$cleanDescription}"
                : $directionText;

            $lockedProduct->update(['stock' => $stockAfter]);

            $movement = StockMovement::create([
                'product_id' => $lockedProduct->id,
                'user_id' => $actor->id,
                'type' => 'adjustment',
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => null,
                'reference_id' => null,
                'reason' => $cleanReason,
                'description' => $storedDescription,
            ]);

            ActivityLogger::log(
                $actor,
                'stock_adjustment',
                "Menyesuaikan stok {$lockedProduct->code} ({$lockedProduct->name}) dari {$stockBefore} menjadi {$stockAfter} {$lockedProduct->unit} ({$directionText}). Alasan: {$cleanReason}."
            );

            return $movement;
        });
    }

    private function assertValidPositiveQuantity(int $quantity, string $minMessage): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages([
                'quantity' => $minMessage,
            ]);
        }

        if ($quantity > self::MAX_STOCK_VALUE) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah stok melebihi batas maksimum sistem.',
            ]);
        }
    }

    private function requireReason(string $reason, string $message): string
    {
        $trimmed = trim($reason);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'reason' => $message,
            ]);
        }

        return mb_substr($trimmed, 0, 100);
    }

    private function normalizeOptionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
