<?php

namespace App\Http\Requests;

use App\Models\Product;

class UpdateProductRequest extends StoreProductRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : (is_numeric($product) ? (int) $product : null);

        return array_merge($this->buildProductRules($productId, false), [
            'remove_image' => ['nullable', 'boolean'],
        ]);
    }
}
