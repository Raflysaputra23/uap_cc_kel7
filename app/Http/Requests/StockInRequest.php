<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['reason', 'description'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed[$field] = trim($this->input($field));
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
        return array_merge($this->baseStockRules(), [
            'quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function baseStockRules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'min:1', 'max:2147483647', 'exists:products,id'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Produk wajib dipilih.',
            'product_id.integer' => 'Produk yang dipilih tidak valid.',
            'product_id.exists' => 'Produk yang dipilih tidak ditemukan.',
            'quantity.required' => 'Jumlah stok wajib diisi.',
            'quantity.integer' => 'Jumlah stok harus berupa bilangan bulat.',
            'quantity.min' => 'Jumlah stok minimal 1.',
            'quantity.max' => 'Jumlah stok melebihi batas maksimum.',
            'actual_stock.required' => 'Stok aktual wajib diisi.',
            'actual_stock.integer' => 'Stok aktual harus berupa bilangan bulat.',
            'actual_stock.min' => 'Stok aktual tidak boleh bernilai negatif.',
            'actual_stock.max' => 'Stok aktual melebihi batas maksimum.',
            'reason.required' => 'Alasan perubahan stok wajib diisi.',
            'reason.max' => 'Alasan perubahan stok maksimal 100 karakter.',
            'description.max' => 'Catatan tambahan maksimal 500 karakter.',
        ];
    }
}
