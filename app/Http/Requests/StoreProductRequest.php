<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['code', 'barcode', 'name', 'unit'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $value = trim($this->input($field));
                $trimmed[$field] = ($field === 'barcode' && $value === '') ? null : $value;
            }
        }

        if ($trimmed !== []) {
            $this->merge($trimmed);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->buildProductRules(null, true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function buildProductRules(?int $ignoreProductId, bool $requireInventoryFields): array
    {
        $uniqueCodeRule = Rule::unique('products', 'code');
        if ($ignoreProductId !== null) {
            $uniqueCodeRule->ignore($ignoreProductId);
        }

        $caseInsensitiveCodeRule = function (string $attribute, mixed $value, Closure $fail) use ($ignoreProductId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $exists = DB::table('products')
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($value)])
                ->when($ignoreProductId !== null, fn ($query) => $query->where('id', '!=', $ignoreProductId))
                ->exists();

            if ($exists) {
                $fail('Kode produk sudah digunakan oleh produk lain.');
            }
        };

        $caseInsensitiveBarcodeRule = function (string $attribute, mixed $value, Closure $fail) use ($ignoreProductId): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $exists = DB::table('products')
                ->whereNotNull('barcode')
                ->whereRaw('LOWER(barcode) = ?', [mb_strtolower($value)])
                ->when($ignoreProductId !== null, fn ($query) => $query->where('id', '!=', $ignoreProductId))
                ->exists();

            if ($exists) {
                $fail('Barcode sudah digunakan oleh produk lain.');
            }
        };

        $inventoryPresence = $requireInventoryFields ? ['required'] : ['sometimes', 'required'];

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'code' => ['required', 'string', 'max:30', $uniqueCodeRule, $caseInsensitiveCodeRule],
            'barcode' => ['nullable', 'string', 'max:64', $caseInsensitiveBarcodeRule],
            'name' => ['required', 'string', 'max:150'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'stock' => array_merge($inventoryPresence, ['integer', 'min:0', 'max:2147483647']),
            'min_stock' => array_merge($inventoryPresence, ['integer', 'min:0', 'max:2147483647']),
            'unit' => ['required', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.required' => 'Kategori produk wajib dipilih.',
            'category_id.exists' => 'Kategori produk yang dipilih tidak ditemukan.',
            'code.required' => 'Kode produk wajib diisi.',
            'code.max' => 'Kode produk maksimal 30 karakter.',
            'code.unique' => 'Kode produk sudah digunakan oleh produk lain.',
            'barcode.max' => 'Barcode maksimal 64 karakter.',
            'name.required' => 'Nama produk wajib diisi.',
            'name.max' => 'Nama produk maksimal 150 karakter.',
            'image.image' => 'File yang diunggah harus berupa gambar.',
            'image.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'purchase_price.required' => 'Harga beli wajib diisi.',
            'purchase_price.numeric' => 'Harga beli harus berupa angka.',
            'purchase_price.min' => 'Harga beli tidak boleh bernilai negatif.',
            'selling_price.required' => 'Harga jual wajib diisi.',
            'selling_price.numeric' => 'Harga jual harus berupa angka.',
            'selling_price.min' => 'Harga jual tidak boleh bernilai negatif.',
            'stock.required' => 'Stok wajib diisi.',
            'stock.integer' => 'Stok harus berupa bilangan bulat.',
            'stock.min' => 'Stok tidak boleh bernilai negatif.',
            'stock.max' => 'Stok melebihi batas maksimum (2.147.483.647).',
            'min_stock.required' => 'Stok minimum wajib diisi.',
            'min_stock.integer' => 'Stok minimum harus berupa bilangan bulat.',
            'min_stock.min' => 'Stok minimum tidak boleh bernilai negatif.',
            'min_stock.max' => 'Stok minimum melebihi batas maksimum (2.147.483.647).',
            'unit.required' => 'Satuan produk wajib diisi.',
            'unit.max' => 'Satuan produk maksimal 20 karakter.',
        ];
    }
}
