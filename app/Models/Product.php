<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'code',
        'barcode',
        'name',
        'image',
        'purchase_price',
        'selling_price',
        'stock',
        'min_stock',
        'unit',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Filter produk aktif.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function hasHistory(): bool
    {
        $hasSaleItems = array_key_exists('sale_items_exists', $this->attributes)
            ? self::toBoolean($this->attributes['sale_items_exists'])
            : $this->saleItems()->exists();

        if ($hasSaleItems) {
            return true;
        }

        return array_key_exists('stock_movements_exists', $this->attributes)
            ? self::toBoolean($this->attributes['stock_movements_exists'])
            : $this->stockMovements()->exists();
    }

    private static function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 't', 'yes', 'on'], true);
        }

        return (bool) $value;
    }

    public function isLowStock(): bool
    {
        return $this->is_active && $this->stock <= $this->min_stock;
    }

    public function imageUrl(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return Storage::disk('public')->url($this->image);
    }
}
